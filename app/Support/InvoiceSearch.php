<?php

namespace App\Support;

use App\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * بحث وفلترة وترتيب قائمة الفواتير (ما عدا الفترة والصلاحيات).
 */
final class InvoiceSearch
{
    public const COLLECTIONS = ['open', 'overdue', 'settled'];

    /** @var array<string, array{0: string, 1: string}> */
    private const SORTS = [
        'oldest' => ['invoice_date', 'asc'],
        'total_desc' => ['total', 'desc'],
        'total_asc' => ['total', 'asc'],
        'profit_desc' => ['profit', 'desc'],
    ];

    /**
     * قيم الفلاتر بعد تنظيفها، كنصوص (الفارغ = غير مفعّل).
     *
     * @return array<string, string>
     */
    public static function filters(Request $request): array
    {
        $text = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $oneOf = fn (string $key, array $allowed) => in_array($text($key), $allowed, true) ? $text($key) : '';
        $amount = function (string $key) use ($text) {
            $value = Digits::normalize($text($key));

            return is_numeric($value) && $value >= 0 ? $value : '';
        };
        $id = fn (string $key) => $request->integer($key) > 0 ? (string) $request->integer($key) : '';

        $collection = $oneOf('collection', self::COLLECTIONS);

        return [
            'q' => $text('q'),
            'shop_id' => $id('shop_id'),
            'user_id' => $id('user_id'),
            'status' => $oneOf('status', [Invoice::STATUS_ACTIVE, Invoice::STATUS_CANCELLED]),
            // حالة التحصيل تخص التقسيط وحده
            'payment' => $collection !== '' ? Invoice::PAYMENT_INSTALLMENT : $oneOf('payment', [Invoice::PAYMENT_CASH, Invoice::PAYMENT_INSTALLMENT]),
            'collection' => $collection,
            'product' => $text('product'),
            'min_total' => $amount('min_total'),
            'max_total' => $amount('max_total'),
            'sort' => $oneOf('sort', array_keys(self::SORTS)),
        ];
    }

    /**
     * كل الفلاتر ما عدا طريقة الدفع وحالة التحصيل (حتى يبقى عدّاد تبويب التقسيط صحيحاً).
     *
     * @param  array<string, string>  $filters
     */
    public static function apply(Builder $query, array $filters): Builder
    {
        $query
            ->when($filters['shop_id'], fn ($q, $id) => $q->where('shop_id', $id))
            ->when($filters['user_id'], fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['status'], fn ($q, $status) => $q->where('status', $status))
            ->when($filters['product'] !== '', fn ($q) => $q->whereHas('items', fn ($items) => $items->where('product_name', 'like', self::like($filters['product']))))
            ->when($filters['min_total'] !== '', fn ($q) => $q->where('total', '>=', (float) $filters['min_total']))
            ->when($filters['max_total'] !== '', fn ($q) => $q->where('total', '<=', (float) $filters['max_total']));

        // كل كلمة يجب أن تطابق شيئاً ما في الفاتورة: «رنا مفرش» = زبونة رنا اشترت مفرشاً
        foreach (preg_split('/\s+/u', $filters['q'], -1, PREG_SPLIT_NO_EMPTY) as $term) {
            self::term($query, $term);
        }

        return $query;
    }

    /** @param array<string, string> $filters */
    public static function applyPayment(Builder $query, array $filters): Builder
    {
        $query->when($filters['payment'], fn ($q, $payment) => $q->where('payment_type', $payment));

        if ($filters['collection'] === '') {
            return $query;
        }

        $query->counted();

        return match ($filters['collection']) {
            'open' => $query->whereColumn('paid', '<', 'total'),
            'overdue' => $query->whereColumn('paid', '<', 'total')->whereDate('next_due_date', '<', today()),
            'settled' => $query->whereColumn('paid', '>=', 'total'),
        };
    }

    /** @param array<string, string> $filters */
    public static function sort(Builder $query, array $filters): Builder
    {
        [$column, $direction] = self::SORTS[$filters['sort']] ?? ['invoice_date', 'desc'];

        return $query->orderBy($column, $direction)->orderBy('id', $direction);
    }

    private static function term(Builder $query, string $term): void
    {
        $digits = (string) Digits::normalize($term);
        $likes = array_unique(array_map(self::like(...), array_filter([$term, $digits], fn ($value) => $value !== '')));

        $query->where(function (Builder $any) use ($likes, $digits) {
            foreach ($likes as $like) {
                foreach (['number', 'verify_code', 'customer_name', 'customer_phone', 'notes'] as $column) {
                    $any->orWhere($column, 'like', $like);
                }
                $any->orWhereHas('items', fn ($items) => $items->where('product_name', 'like', $like))
                    ->orWhereHas('shop', fn ($shop) => $shop->where('name', 'like', $like))
                    ->orWhereHas('seller', fn ($seller) => $seller->where('name', 'like', $like));
            }

            // مبلغ الفاتورة أو تاريخها
            if (is_numeric($digits)) {
                $any->orWhere('total', (float) $digits);
            }
            if (preg_match('#^(\d{4})[-/](\d{1,2})[-/](\d{1,2})$#', $digits, $date)) {
                $any->orWhereDate('invoice_date', sprintf('%04d-%02d-%02d', $date[1], $date[2], $date[3]));
            }
        });
    }

    private static function like(string $value): string
    {
        return '%'.addcslashes($value, '%_\\').'%';
    }
}
