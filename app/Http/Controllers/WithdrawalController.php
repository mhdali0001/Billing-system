<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalaryPayoutRequest;
use App\Models\SalaryPayout;
use App\Models\User;
use App\Services\SalaryService;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * سحوبات الرواتب: ما دُفع للبائعين من رواتبهم وعمولاتهم، ومن له رصيد الآن.
 * سحوبات المالك في OwnerWithdrawalController، والحذف عبر salary-payouts.destroy.
 */
class WithdrawalController extends Controller
{
    public function __construct(private readonly SalaryService $salaries) {}

    public function index(Request $request): Response
    {
        $range = DateRange::fromRequest($request, 'month');
        $userId = $request->integer('user_id');
        $sellers = $this->sellers();

        $query = SalaryPayout::query()
            ->whereBetween('paid_on', $range->bounds())
            ->when($userId, fn ($q) => $q->where('user_id', $userId));

        $total = (float) (clone $query)->sum('amount');
        $names = User::query()->pluck('name', 'id');

        $payouts = $query->orderByDesc('paid_on')->orderByDesc('id')->paginate(25)->withQueryString()
            ->through(fn (SalaryPayout $payout) => [
                'id' => $payout->id,
                'paid_on' => $payout->paid_on->toDateString(),
                'seller_id' => $payout->user_id,
                'seller' => $names[$payout->user_id] ?? '—',
                'amount' => (float) $payout->amount,
                'currency' => $payout->currency,
                'syp_amount' => (float) $payout->syp_amount,
                'exchange_rate' => (float) $payout->exchange_rate,
                'note' => $payout->note,
                'by' => $names[$payout->created_by] ?? '—',
            ]);

        return Inertia::render('withdrawals/Index', [
            'payouts' => $payouts,
            'total' => round($total, 2),
            'sellers' => $sellers,
            'due' => round($sellers->sum(fn (array $s) => max(0, $s['balance'])), 2),
            'pending' => round($sellers->sum('pending_commissions'), 2),
            'dueSyp' => round($sellers->sum(fn (array $s) => max(0, $s['balance_syp'])), 2),
            'range' => $range->toArray(),
            'filters' => ['user_id' => $userId ? (string) $userId : ''],
        ]);
    }

    public function create(Request $request): Response
    {
        $sellers = $this->sellers()->filter(fn (array $seller) => $seller['balance'] > 0 || $seller['balance_syp'] > 0)->values();
        $userId = $request->integer('user_id');

        return Inertia::render('withdrawals/Form', [
            'sellers' => $sellers,
            'defaults' => [
                'user_id' => $sellers->contains('id', $userId) ? $userId : '',
                'paid_on' => today()->toDateString(),
                'exchange_rate' => $this->salaries->lastRate(),
            ],
        ]);
    }

    public function store(SalaryPayoutRequest $request): RedirectResponse
    {
        // البائع والتاريخ؛ المبلغ والعملة وسعر الصرف في SalaryPayoutRequest
        $seller = $request->validate([
            'user_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('users', 'id')->where('role', User::ROLE_SELLER)],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [], ['user_id' => 'البائع', 'paid_on' => 'التاريخ']);
        $data = $request->validated();

        $this->salaries->payout(
            User::query()->findOrFail($seller['user_id']),
            (string) $data['amount'],
            $data['note'] ?? null,
            $request->user(),
            $seller['paid_on'],
            $data['currency'],
            isset($data['exchange_rate']) ? (string) $data['exchange_rate'] : null,
        );

        return redirect()->route('withdrawals.index')->with('success', 'تم تسجيل سحب الراتب.');
    }

    /** @return \Illuminate\Support\Collection<int, array<string, mixed>> */
    private function sellers()
    {
        $this->salaries->accrueAll();

        return User::query()->where('role', User::ROLE_SELLER)->orderBy('name')->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'next_due' => $this->salaries->nextDueDate($user)?->toDateString(),
                ...$this->salaries->balance($user),
            ]);
    }
}
