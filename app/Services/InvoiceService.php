<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * إنشاء الفواتير وتعديلها وإلغاؤها.
 * المجاميع تُحسب هنا على الخادم دائماً، ولا يُعتمد على الأرقام القادمة من المتصفح.
 */
class InvoiceService
{
    public function __construct(private readonly InstallmentService $installments) {}

    /**
     * @param  array<int, array{product_name: string, quantity: mixed, unit_price: mixed, unit_cost: mixed}>  $items
     * @return array{items: array<int, array<string, string>>, subtotal: string, discount: string, total: string, total_cost: string, profit: string}
     */
    public function calculate(array $items, mixed $discount = 0): array
    {
        $rows = [];
        $subtotal = 0;
        $totalCost = 0;

        foreach ($items as $item) {
            $quantityHundredths = (int) round(((float) $item['quantity']) * 100);
            $unitPrice = Money::toCents($item['unit_price']);
            $unitCost = Money::toCents($item['unit_cost']);

            $lineTotal = (int) round($quantityHundredths * $unitPrice / 100);
            $lineCost = (int) round($quantityHundredths * $unitCost / 100);

            $rows[] = [
                'product_name' => Str::squish((string) $item['product_name']),
                'quantity' => number_format($quantityHundredths / 100, 2, '.', ''),
                'unit_price' => Money::fromCents($unitPrice),
                'unit_cost' => Money::fromCents($unitCost),
                'line_total' => Money::fromCents($lineTotal),
                'line_cost' => Money::fromCents($lineCost),
            ];

            $subtotal += $lineTotal;
            $totalCost += $lineCost;
        }

        $discountCents = max(0, min(Money::toCents($discount), $subtotal));
        $total = $subtotal - $discountCents;

        return [
            'items' => $rows,
            'subtotal' => Money::fromCents($subtotal),
            'discount' => Money::fromCents($discountCents),
            'total' => Money::fromCents($total),
            'total_cost' => Money::fromCents($totalCost),
            'profit' => Money::fromCents($total - $totalCost),
        ];
    }

    /**
     * عمولة البائع = نسبته × ربح الفاتورة (الإجمالي بعد الخصم − التكلفة)، بالسنت.
     * الفاتورة الخاسرة لا عمولة عليها (لا تُخصم من البائع).
     */
    public static function commission(string|int|float $profit, string|int|float|null $rate): string
    {
        $profitCents = Money::toCents($profit);
        $rateHundredths = (int) round(((float) $rate) * 100); // 12.5% → 1250

        if ($profitCents <= 0 || $rateHundredths <= 0) {
            return Money::fromCents(0);
        }

        return Money::fromCents((int) round($profitCents * $rateHundredths / 10000));
    }

    /**
     * إنشاء فاتورة. إذا حملت client_uuid سبق حفظه تُعاد الفاتورة الموجودة بدل إنشاء نسخة ثانية
     * (wasRecentlyCreated = false)، فإعادة إرسال نفس الفاتورة بعد انقطاع الاتصال لا تكررها.
     *
     * @param  array<string, mixed>  $data  بيانات مُتحقق منها: shop_id, user_id, invoice_date, items, discount, customer_name, customer_phone, notes
     *                                      واختيارياً: client_uuid, offline_created_at
     */
    public function create(array $data, User $actor): Invoice
    {
        $clientUuid = $data['client_uuid'] ?? null;

        if ($existing = $this->findByClientUuid($clientUuid, $actor)) {
            return $existing;
        }

        // بائعان يحفظان في نفس اللحظة قد يحصلان على نفس الرقم التسلسلي؛ القيد الفريد يرفض الثاني فنعيد المحاولة.
        // (DB::transaction تعيد المحاولة تلقائياً عند الـ deadlock)
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn () => $this->insert($data, $actor), 3);
            } catch (UniqueConstraintViolationException $e) {
                // نسختان من نفس الفاتورة وصلتا معاً: الأولى حُفظت، فنعيدها للثانية
                if ($existing = $this->findByClientUuid($clientUuid, $actor)) {
                    return $existing;
                }
                if ($attempt >= 5) {
                    throw $e;
                }
            }
        }
    }

    /**
     * الفاتورة المحفوظة سابقاً بهذا الرمز (إن وُجدت). الرمز يخص من أنشأها فقط:
     * إن كان لفاتورة أنشأها مستخدم آخر يُرفض الطلب (409) ولا تُكشف تلك الفاتورة.
     */
    public function findByClientUuid(?string $clientUuid, User $actor): ?Invoice
    {
        if ($clientUuid === null || $clientUuid === '') {
            return null;
        }

        $invoice = Invoice::query()->where('client_uuid', Str::lower($clientUuid))->first();

        if ($invoice && (int) $invoice->created_by !== (int) $actor->id) {
            abort(409, 'رمز هذه الفاتورة مستخدم في فاتورة أخرى.');
        }

        return $invoice;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function insert(array $data, User $actor): Invoice
    {
        $calc = $this->calculate($data['items'], $data['discount'] ?? 0);
        $date = Carbon::parse($data['invoice_date']);
        $year = (int) $date->year;

        $sequence = ((int) Invoice::query()->where('year', $year)->lockForUpdate()->max('sequence')) + 1;

        // نسبة البائع وقت إنشاء الفاتورة تُحفظ معها، فلا يغيّرها تعديل نسبته لاحقاً
        $rate = $this->currentRate((int) $data['user_id']);

        $invoice = Invoice::create([
            'number' => sprintf('%d-%04d', $year, $sequence),
            'year' => $year,
            'sequence' => $sequence,
            'shop_id' => $data['shop_id'],
            'user_id' => $data['user_id'],
            'customer_name' => $data['customer_name'] ?? null,
            'customer_phone' => $data['customer_phone'] ?? null,
            'invoice_date' => $date->toDateString(),
            'subtotal' => $calc['subtotal'],
            'discount' => $calc['discount'],
            'total' => $calc['total'],
            'total_cost' => $calc['total_cost'],
            'profit' => $calc['profit'],
            'commission_rate' => $rate,
            'commission' => self::commission($calc['profit'], $rate),
            'status' => Invoice::STATUS_ACTIVE,
            'notes' => $data['notes'] ?? null,
            'created_by' => $actor->id,
            'client_uuid' => isset($data['client_uuid']) ? Str::lower($data['client_uuid']) : null,
            'offline_created_at' => $data['offline_created_at'] ?? null,
        ]);

        $invoice->items()->createMany($calc['items']);
        $this->installments->apply($invoice, ['payment_type' => Invoice::PAYMENT_CASH, ...$data], $actor);

        return $invoice;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Invoice $invoice, array $data, User $actor): Invoice
    {
        return DB::transaction(function () use ($invoice, $data, $actor) {
            $calc = $this->calculate($data['items'], $data['discount'] ?? 0);

            // نفس البائع: تبقى النسبة المحفوظة في الفاتورة. بائع آخر: نسبته الحالية.
            $rate = (int) $data['user_id'] === (int) $invoice->user_id
                ? (string) $invoice->commission_rate
                : $this->currentRate((int) $data['user_id']);

            $invoice->update([
                'shop_id' => $data['shop_id'],
                'user_id' => $data['user_id'],
                'customer_name' => $data['customer_name'] ?? null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'invoice_date' => Carbon::parse($data['invoice_date'])->toDateString(),
                'subtotal' => $calc['subtotal'],
                'discount' => $calc['discount'],
                'total' => $calc['total'],
                'total_cost' => $calc['total_cost'],
                'profit' => $calc['profit'],
                'commission_rate' => $rate,
                'commission' => self::commission($calc['profit'], $rate),
                'notes' => $data['notes'] ?? null,
            ]);

            InvoiceItem::query()->where('invoice_id', $invoice->id)->delete();
            $invoice->items()->createMany($calc['items']);
            $this->installments->apply($invoice, $data, $actor);

            return $invoice->refresh();
        });
    }

    /** النسبة الحالية للبائع (المدير لا عمولة له) */
    private function currentRate(int $userId): string
    {
        $user = User::query()->find($userId, ['id', 'role', 'commission_rate']);

        return $user && $user->isSeller() ? number_format((float) $user->commission_rate, 2, '.', '') : '0.00';
    }

    public function cancel(Invoice $invoice, User $actor, ?string $reason = null): void
    {
        $invoice->update([
            'status' => Invoice::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'cancelled_by' => $actor->id,
            'cancel_reason' => $reason,
        ]);
    }

    public function restore(Invoice $invoice): void
    {
        $invoice->update([
            'status' => Invoice::STATUS_ACTIVE,
            'cancelled_at' => null,
            'cancelled_by' => null,
            'cancel_reason' => null,
        ]);
    }

    /**
     * أسماء المنتجات المستخدمة سابقاً (الأكثر استخداماً أولاً) لاقتراحها أثناء الكتابة.
     *
     * @return array<int, string>
     */
    public function productSuggestions(int $limit = 400): array
    {
        $used = InvoiceItem::query()
            ->select('product_name')
            ->selectRaw('COUNT(*) as uses')
            ->groupBy('product_name')
            ->orderByDesc('uses')
            ->limit($limit)
            ->pluck('product_name');

        // المستعملة أولاً (أزرار «الأكثر بيعاً»)، ثم منتجات القائمة التي لم تُبع بعد
        return $used->concat(Product::query()->orderBy('name')->pluck('name'))->unique()->values()->all();
    }

    /**
     * آخر سعر وتكلفة لكل منتج من الفواتير غير الملغاة، لتعبئتهما تلقائياً في الفاتورة الجديدة.
     * البائع يأخذها من فواتيره فقط: أسعار غيره وتكاليفهم لا تصل إلى متصفحه.
     *
     * سعر المنتج وتكلفته في قائمة المنتجات (إن حُدّدا) يسبقان آخر فاتورة.
     *
     * @return array<string, array<string, mixed>>
     */
    public function lastPrices(User $user, int $limit = 400): array
    {
        $lastIds = InvoiceItem::query()
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.status', Invoice::STATUS_ACTIVE)
            ->when(! $user->isAdmin(), fn ($query) => $query->where('invoices.user_id', $user->id))
            ->groupBy('invoice_items.product_name')
            ->selectRaw('MAX(invoice_items.id)');

        $prices = InvoiceItem::query()
            ->whereIn('id', $lastIds)
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'product_name', 'unit_price', 'unit_cost'])
            ->mapWithKeys(fn (InvoiceItem $item) => [$item->product_name => [
                'unit_price' => (float) $item->unit_price,
                'unit_cost' => (float) $item->unit_cost,
            ]])
            ->all();

        foreach (Product::query()->get() as $product) {
            $listed = array_map('floatval', array_filter(
                ['unit_price' => $product->unit_price, 'unit_cost' => $product->unit_cost],
                fn ($value) => $value !== null,
            ));
            if ($listed) {
                $prices[$product->name] = [...($prices[$product->name] ?? []), ...$listed, 'listed' => array_keys($listed)];
            }
        }

        return $prices;
    }
}
