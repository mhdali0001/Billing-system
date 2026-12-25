<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalaryPayoutRequest;
use App\Models\SalaryEntry;
use App\Models\SalaryPayout;
use App\Models\User;
use App\Services\SalaryService;
use App\Support\Digits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SalaryController extends Controller
{
    public function __construct(private readonly SalaryService $salaries) {}

    /** المدير: كل البائعين وأرصدتهم. */
    public function index(): Response
    {
        $this->salaries->accrueAll();

        $sellers = User::query()->where('role', User::ROLE_SELLER)
            ->orderByDesc('is_active')->orderBy('name')->get();

        return Inertia::render('salaries/Index', [
            'sellers' => $sellers->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'is_active' => (bool) $user->is_active,
                ...$this->terms($user),
                ...$this->salaries->balance($user),
            ]),
        ]);
    }

    /** المدير: صفحة بائع واحد. */
    public function show(User $user): Response
    {
        abort_unless($user->isSeller(), 404);

        return $this->page($user, manage: true);
    }

    /** البائع: راتبه ومستحقاته. */
    public function mine(Request $request): Response
    {
        abort_unless($request->user()->isSeller(), 404);

        return $this->page($request->user(), manage: false);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isSeller(), 404);

        $request->merge(['salary_amount' => Digits::normalize($request->input('salary_amount'))]);

        $data = $request->validate([
            'salary_amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999'],
            'salary_currency' => ['nullable', Rule::in(array_keys(SalaryService::CURRENCIES))],
            'salary_type' => ['required', Rule::in(array_keys(SalaryService::TYPES))],
            'salary_starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.today()->subYear()->toDateString()],
        ], [], [
            'salary_amount' => 'الراتب',
            'salary_type' => 'نوع الراتب',
            'salary_starts_on' => 'تاريخ البداية',
        ]);

        $this->salaries->configure($user, $data['salary_amount'], $data['salary_type'], $data['salary_starts_on'], $data['salary_currency'] ?? 'USD');

        return back()->with('success', 'تم حفظ الراتب.');
    }

    /** المدير: تسجيل دفعة للبائع. */
    public function pay(SalaryPayoutRequest $request, User $user): RedirectResponse
    {
        abort_unless($user->isSeller(), 404);

        return $this->record($request, $user);
    }

    /** البائع: سحب من رصيده. */
    public function withdraw(SalaryPayoutRequest $request): RedirectResponse
    {
        abort_unless($request->user()->isSeller(), 404);

        return $this->record($request, $request->user());
    }

    public function destroyPayout(SalaryPayout $payout): RedirectResponse
    {
        $payout->delete();

        return back()->with('success', 'تم حذف السحب وعاد المبلغ إلى رصيد البائع.');
    }

    private function record(SalaryPayoutRequest $request, User $seller): RedirectResponse
    {
        $data = $request->validated();

        $this->salaries->payout($seller, (string) $data['amount'], $data['note'] ?? null, $request->user(),
            currency: $data['currency'], rate: isset($data['exchange_rate']) ? (string) $data['exchange_rate'] : null);

        return back()->with('success', 'تم تسجيل السحب.');
    }

    /** @return array<string, mixed> */
    private function terms(User $user): array
    {
        return [
            'salary_amount' => (float) $user->salary_amount,
            'salary_type' => $user->salary_type ?? 'monthly',
            'salary_currency' => $user->salary_currency ?? 'USD',
            'salary_type_label' => SalaryService::TYPES[$user->salary_type] ?? SalaryService::TYPES['monthly'],
            'salary_starts_on' => $user->salary_starts_on?->toDateString(),
            'next_due' => $this->salaries->nextDueDate($user)?->toDateString(),
        ];
    }

    private function page(User $user, bool $manage): Response
    {
        $this->salaries->accrue($user);
        $user->refresh();

        return Inertia::render('salaries/Show', [
            'canManage' => $manage,
            'seller' => [
                'id' => $user->id,
                'name' => $user->name,
                'commission_rate' => (float) $user->commission_rate,
                ...$this->terms($user),
            ],
            'totals' => $this->salaries->balance($user),
            'types' => SalaryService::TYPES,
            'currencies' => SalaryService::CURRENCIES,
            'lastRate' => $this->salaries->lastRate(),
            'entries' => SalaryEntry::query()->where('user_id', $user->id)
                ->orderByDesc('period_start')->limit(60)->get()
                ->map(fn (SalaryEntry $entry) => [
                    'id' => $entry->id,
                    'period_start' => $entry->period_start->toDateString(),
                    'period_end' => $entry->period_end->toDateString(),
                    'type_label' => SalaryService::TYPES[$entry->type] ?? $entry->type,
                    'amount' => (float) $entry->amount,
                    'currency' => $entry->currency,
                ]),
            'payouts' => SalaryPayout::query()->where('user_id', $user->id)->with('creator')
                ->orderByDesc('id')->limit(100)->get()
                ->map(fn (SalaryPayout $payout) => [
                    'id' => $payout->id,
                    'paid_on' => $payout->paid_on->toDateString(),
                    'amount' => (float) $payout->amount,
                    'currency' => $payout->currency,
                    'syp_amount' => (float) $payout->syp_amount,
                    'exchange_rate' => (float) $payout->exchange_rate,
                    'note' => $payout->note,
                    'by' => $payout->creator->name,
                ]),
        ]);
    }
}
