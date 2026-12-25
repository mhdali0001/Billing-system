<?php

namespace App\Services;

use App\Models\Installment;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الأقساط والتحصيل. كل الحساب بالسنت.
 * الدفعة الأولى تُطرح من الإجمالي، والباقي يُقسَّم على الأقساط (آخر قسط يأخذ الكسر).
 * الدفعات اللاحقة تسدد الأقساط بالترتيب: الأقدم أولاً.
 */
class InstallmentService
{
    public const FREQUENCIES = ['weekly' => 'أسبوعي', 'monthly' => 'شهري'];

    public const MAX_COUNT = 60;

    /** @return array<int, array{sequence: int, due_date: string, cents: int}> */
    public function schedule(int $remainingCents, int $count, string $frequency, string $firstDue): array
    {
        $first = CarbonImmutable::parse($firstDue);
        $each = intdiv($remainingCents, $count);
        $rows = [];

        for ($k = 0; $k < $count; $k++) {
            $rows[] = [
                'sequence' => $k + 1,
                'due_date' => ($frequency === 'weekly' ? $first->addWeeks($k) : $first->addMonthsNoOverflow($k))->toDateString(),
                'cents' => $k === $count - 1 ? $remainingCents - $each * ($count - 1) : $each,
            ];
        }

        return $rows;
    }

    /**
     * يطبّق طريقة الدفع على فاتورة أُنشئت أو عُدّلت للتو (داخل معاملة InvoiceService).
     * بدون payment_type تبقى الخطة كما هي.
     *
     * @param  array<string, mixed>  $data
     */
    public function apply(Invoice $invoice, array $data, User $actor): void
    {
        $type = $data['payment_type'] ?? $invoice->payment_type ?? Invoice::PAYMENT_CASH;

        if ($type === Invoice::PAYMENT_CASH) {
            InvoicePayment::query()->where('invoice_id', $invoice->id)->delete();
            Installment::query()->where('invoice_id', $invoice->id)->delete();
            $invoice->update([
                'payment_type' => $type,
                'installments_count' => null,
                'installment_frequency' => null,
                'first_due_date' => null,
                'paid' => $invoice->total,
                'next_due_date' => null,
            ]);

            return;
        }

        if (isset($data['payment_type'])) {
            $invoice->update([
                'payment_type' => $type,
                'installments_count' => (int) $data['installments_count'],
                'installment_frequency' => $data['installment_frequency'],
                'first_due_date' => $data['first_due_date'],
            ]);
            $this->setDownPayment($invoice, Money::toCents($data['down_payment'] ?? 0), $actor);
        }

        $down = Money::toCents(InvoicePayment::query()->where('invoice_id', $invoice->id)->where('is_down_payment', true)->sum('amount'));
        $remaining = max(0, Money::toCents($invoice->total) - $down);

        Installment::query()->where('invoice_id', $invoice->id)->delete();

        if ($remaining > 0) {
            foreach ($this->schedule($remaining, $invoice->installments_count, $invoice->installment_frequency, $invoice->first_due_date->toDateString()) as $row) {
                Installment::create([
                    'invoice_id' => $invoice->id,
                    'sequence' => $row['sequence'],
                    'due_date' => $row['due_date'],
                    'amount' => Money::fromCents($row['cents']),
                ]);
            }
        }

        $this->refresh($invoice);
    }

    private function setDownPayment(Invoice $invoice, int $cents, User $actor): void
    {
        $query = InvoicePayment::query()->where('invoice_id', $invoice->id)->where('is_down_payment', true);

        if ($cents <= 0) {
            $query->delete();

            return;
        }

        if ($payment = $query->first()) {
            $payment->update(['amount' => Money::fromCents($cents), 'paid_on' => $invoice->invoice_date]);

            return;
        }

        InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'amount' => Money::fromCents($cents),
            'paid_on' => $invoice->invoice_date,
            'is_down_payment' => true,
            'received_by' => $actor->id,
        ]);
    }

    /** يعيد حساب المدفوع وتاريخ أقدم قسط غير مسدد. */
    public function refresh(Invoice $invoice): void
    {
        $paid = Money::toCents(InvoicePayment::query()->where('invoice_id', $invoice->id)->sum('amount'));
        $next = collect($this->allocation($invoice))->first(fn (array $row) => $row['paid_cents'] < $row['cents']);

        $invoice->update(['paid' => Money::fromCents($paid), 'next_due_date' => $next['due_date'] ?? null]);
    }

    /** @return array<int, array{sequence: int, due_date: string, cents: int, paid_cents: int, status: string}> */
    public function allocation(Invoice $invoice): array
    {
        $available = Money::toCents(InvoicePayment::query()->where('invoice_id', $invoice->id)->where('is_down_payment', false)->sum('amount'));
        $today = today()->toDateString();

        return Installment::query()->where('invoice_id', $invoice->id)->orderBy('sequence')->get()
            ->map(function (Installment $installment) use (&$available, $today) {
                $cents = Money::toCents($installment->amount);
                $paid = min($cents, $available);
                $available -= $paid;
                $due = $installment->due_date->toDateString();

                return [
                    'sequence' => $installment->sequence,
                    'due_date' => $due,
                    'cents' => $cents,
                    'paid_cents' => $paid,
                    'status' => match (true) {
                        $paid >= $cents => 'paid',
                        $due < $today => 'overdue',
                        $paid > 0 => 'partial',
                        default => 'upcoming',
                    },
                ];
            })->all();
    }

    /** القفل على الفاتورة يمنع دفعتين متزامنتين تتجاوزان المتبقي. */
    public function pay(Invoice $invoice, string $amount, string $paidOn, ?string $note, User $by): void
    {
        DB::transaction(function () use ($invoice, $amount, $paidOn, $note, $by) {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->isCancelled() || ! $locked->isInstallment()) {
                throw ValidationException::withMessages(['amount' => 'لا يمكن تسجيل دفعة على هذه الفاتورة.']);
            }
            if (Money::toCents($amount) > Money::toCents($locked->total) - Money::toCents($locked->paid)) {
                throw ValidationException::withMessages(['amount' => 'المبلغ أكبر من المتبقي على الفاتورة.']);
            }

            InvoicePayment::create([
                'invoice_id' => $locked->id,
                'amount' => $amount,
                'paid_on' => $paidOn,
                'note' => $note,
                'received_by' => $by->id,
            ]);
            $this->refresh($locked);
        });
    }

    public function deletePayment(InvoicePayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);
            $payment->delete();
            $this->refresh($invoice);
        });
    }

    /**
     * ذمم الزبائن الآن (لا ترتبط بفترة): غير المحصّل، والمتأخر منه.
     *
     * @return array{outstanding: float, overdue: float, overdue_count: int}
     */
    public function receivables(?int $shopId = null, ?int $userId = null): array
    {
        $open = Invoice::query()->counted()
            ->where('payment_type', Invoice::PAYMENT_INSTALLMENT)
            ->whereColumn('paid', '<', 'total')
            ->when($shopId, fn ($q) => $q->where('shop_id', $shopId))
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->get();

        $outstanding = 0;
        $overdue = 0;
        $late = 0;

        foreach ($open as $invoice) {
            $outstanding += Money::toCents($invoice->total) - Money::toCents($invoice->paid);
            $due = 0;
            foreach ($this->allocation($invoice) as $row) {
                if ($row['status'] === 'overdue') {
                    $due += $row['cents'] - $row['paid_cents'];
                }
            }
            $overdue += $due;
            $late += $due > 0 ? 1 : 0;
        }

        return ['outstanding' => $outstanding / 100, 'overdue' => $overdue / 100, 'overdue_count' => $late];
    }
}
