<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\SalaryEntry;
use App\Models\SalaryPayout;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الرصيد المستحق للبائع = رواتب الفترات المكتملة + عمولات فواتيره غير الملغاة − ما سحبه.
 * عمولة فاتورة التقسيط تتاح بنسبة ما حُصّل من الزبون، والباقي «معلّق».
 * لا توجد مهمة مجدولة: الرواتب المستحقة تُسجَّل عند أول قراءة بعد اكتمال الفترة.
 */
class SalaryService
{
    public const TYPES = ['weekly' => 'أسبوعي', 'monthly' => 'شهري'];

    public function accrueAll(): void
    {
        User::query()
            ->where('role', User::ROLE_SELLER)
            ->where('is_active', true)
            ->where('salary_amount', '>', 0)
            ->get()
            ->each(fn (User $user) => $this->accrue($user));
    }

    public function accrue(User $user): void
    {
        DB::transaction(function () use ($user) {
            $seller = User::query()->lockForUpdate()->find($user->id);

            if (! $seller || ! $this->earns($seller)) {
                return;
            }

            $today = CarbonImmutable::today();
            $accrued = $seller->salary_accrued_until?->toDateString();
            $done = null;

            for ($k = 0; ; $k++) {
                $start = $this->boundary($seller, $k);
                $next = $this->boundary($seller, $k + 1);

                if ($next->greaterThan($today)) {
                    break;
                }
                if ($accrued !== null && $start->toDateString() < $accrued) {
                    continue;
                }

                SalaryEntry::create([
                    'user_id' => $seller->id,
                    'type' => $seller->salary_type,
                    'period_start' => $start,
                    'period_end' => $next->subDay(),
                    'amount' => $seller->salary_amount,
                ]);
                $done = $next;
            }

            if ($done) {
                $seller->forceFill(['salary_accrued_until' => $done])->save();
                $user->setRawAttributes($seller->getAttributes(), true);
            }
        });
    }

    /** تاريخ استحقاق الفترة الجارية، أو null إن لم يكن له راتب. */
    public function nextDueDate(User $user): ?CarbonImmutable
    {
        if (! $this->earns($user)) {
            return null;
        }

        $accrued = $user->salary_accrued_until?->toDateString();

        for ($k = 0; ; $k++) {
            if ($accrued === null || $this->boundary($user, $k)->toDateString() >= $accrued) {
                return $this->boundary($user, $k + 1);
            }
        }
    }

    /**
     * يغيّر راتب البائع. ما استُحق قبل التغيير يُسجَّل بالقيمة القديمة.
     * تغيير النوع أو تاريخ البداية يبدأ دورة جديدة لا تتداخل مع ما احتُسب.
     */
    public function configure(User $user, float|string $amount, string $type, string $startsOn): void
    {
        $this->accrue($user);
        $user->refresh();

        $restart = (float) $user->salary_amount <= 0
            || $user->salary_type !== $type
            || $user->salary_starts_on?->toDateString() !== $startsOn;

        $values = ['salary_amount' => $amount, 'salary_type' => $type];

        if ($restart) {
            $accrued = $user->salary_accrued_until?->toDateString();
            $values['salary_starts_on'] = $accrued !== null && $startsOn < $accrued ? $accrued : $startsOn;
        }

        $user->forceFill($values)->save();
        $this->accrue($user);
    }

    /** بعد إعادة تفعيل بائع: فترة التعطيل لا يُستحق عنها راتب. */
    public function skipToToday(User $user): void
    {
        if ($user->salary_starts_on === null) {
            return;
        }

        $today = today()->toDateString();
        $user->forceFill(['salary_starts_on' => $today, 'salary_accrued_until' => $today])->save();
    }

    /** @return array{salaries: float, commissions: float, pending_commissions: float, paid: float, balance: float} */
    public function balance(User $user): array
    {
        $salaries = Money::toCents(SalaryEntry::query()->where('user_id', $user->id)->sum('amount'));
        $commissions = Money::toCents(Invoice::query()->counted()->where('user_id', $user->id)->sum('commission'));
        $pending = $this->pendingCommissionCents($user);
        $commissions -= $pending;
        $paid = Money::toCents(SalaryPayout::query()->where('user_id', $user->id)->sum('amount'));

        return [
            'salaries' => (float) Money::fromCents($salaries),
            'commissions' => (float) Money::fromCents($commissions),
            'pending_commissions' => (float) Money::fromCents($pending),
            'paid' => (float) Money::fromCents($paid),
            'balance' => (float) Money::fromCents($salaries + $commissions - $paid),
        ];
    }

    private function pendingCommissionCents(User $user): int
    {
        return (int) Invoice::query()->counted()
            ->where('user_id', $user->id)
            ->where('payment_type', Invoice::PAYMENT_INSTALLMENT)
            ->whereColumn('paid', '<', 'total')
            ->get(['total', 'paid', 'commission'])
            ->sum(function (Invoice $invoice) {
                $commission = Money::toCents($invoice->commission);

                return $commission - intdiv($commission * Money::toCents($invoice->paid), Money::toCents($invoice->total));
            });
    }

    /** يسجّل سحباً لا يتجاوز الرصيد. القفل يمنع سحبين متزامنين من الرصيد نفسه. */
    public function payout(User $seller, string $amount, ?string $note, User $by): SalaryPayout
    {
        $this->accrue($seller);

        return DB::transaction(function () use ($seller, $amount, $note, $by) {
            User::query()->lockForUpdate()->find($seller->id);

            if (Money::toCents($amount) > Money::toCents($this->balance($seller)['balance'])) {
                throw ValidationException::withMessages(['amount' => 'المبلغ أكبر من الرصيد المتاح.']);
            }

            return SalaryPayout::create([
                'user_id' => $seller->id,
                'amount' => $amount,
                'paid_on' => today(),
                'note' => $note,
                'created_by' => $by->id,
            ]);
        });
    }

    private function earns(User $user): bool
    {
        return $user->isSeller() && $user->is_active
            && (float) $user->salary_amount > 0 && $user->salary_starts_on !== null;
    }

    private function boundary(User $user, int $k): CarbonImmutable
    {
        $start = CarbonImmutable::parse($user->salary_starts_on->toDateString());

        return $user->salary_type === 'weekly' ? $start->addWeeks($k) : $start->addMonthsNoOverflow($k);
    }
}
