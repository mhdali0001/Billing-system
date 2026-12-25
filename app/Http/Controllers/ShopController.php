<?php

namespace App\Http\Controllers;

use App\Http\Presenters\InvoicePresenter;
use App\Http\Presenters\ReportPresenter;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\SalaryEntry;
use App\Models\Shop;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\FinanceReport;
use App\Services\InstallmentService;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ShopController extends Controller
{
    public function index(FinanceReport $report): Response
    {
        $month = DateRange::forPeriod('month');

        $shops = Shop::query()
            ->with('users:id,name')
            ->withSum(['invoices as month_sales' => fn ($q) => $q->counted()->whereBetween('invoice_date', $month->bounds())], 'total')
            ->withSum(['invoices as month_profit' => fn ($q) => $q->counted()->whereBetween('invoice_date', $month->bounds())], 'profit')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $net = $report->byShop($month)['rows']->mapWithKeys(fn (array $row) => [$row['shop']->id => $row['net_profit']]);

        return Inertia::render('shops/Index', [
            'shops' => $shops->map(fn (Shop $shop) => [
                'id' => $shop->id,
                'name' => $shop->name,
                'address' => $shop->address,
                'is_active' => (bool) $shop->is_active,
                'month_sales' => round((float) $shop->month_sales, 2),
                'month_profit' => round((float) $shop->month_profit, 2),
                'month_net' => $net->get($shop->id),
                'users' => $shop->users->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])->values(),
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('shops/Form', [
            'shop' => null,
            'sellers' => $this->sellers(),
            'linked' => [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $shop = Shop::create($data);
        $shop->users()->sync($data['user_ids'] ?? []);

        return redirect()->route('shops.show', $shop)->with('success', "تم إنشاء المحل «{$shop->name}».");
    }

    public function show(Request $request, Shop $shop, FinanceReport $report): Response
    {
        $range = DateRange::fromRequest($request, 'month');
        $bounds = $range->bounds();

        $shop->load('users');

        return Inertia::render('shops/Show', [
            'shop' => [
                'id' => $shop->id,
                'name' => $shop->name,
                'address' => $shop->address,
                'phone' => $shop->phone,
                'is_active' => (bool) $shop->is_active,
                'users' => $shop->users->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'is_active' => (bool) $user->is_active,
                ])->values(),
            ],
            'range' => $range->toArray(),
            'summary' => $report->summary($range, $shop->id),
            'receivables' => app(InstallmentService::class)->receivables($shop->id),
            // رواتب الليرة لا تدخل الربح حتى تُسحب؛ ننبّه إليها حتى لا يبدو المحل أربح مما هو
            'sypAccrued' => (float) SalaryEntry::query()->where('currency', 'SYP')->whereBetween('period_end', $bounds)
                ->whereIn('user_id', $shop->users->pluck('id'))->sum('amount'),
            'sellers' => ReportPresenter::bySeller($report->bySeller($range, $shop->id)),
            'invoices' => $shop->invoices()->with('seller')->whereBetween('invoice_date', $bounds)
                ->orderByDesc('invoice_date')->orderByDesc('id')->limit(10)->get()
                ->map(fn (Invoice $invoice) => InvoicePresenter::row($invoice)),
            'expenses' => $shop->expenses()->with('category')->whereBetween('expense_date', $bounds)
                ->orderByDesc('expense_date')->orderByDesc('id')->limit(10)->get()
                ->map(fn (Expense $expense) => [
                    'id' => $expense->id,
                    'expense_date' => $expense->expense_date->format('Y-m-d'),
                    'category' => $expense->category->name,
                    'description' => $expense->description,
                    'amount' => $expense->amount,
                ]),
            'withdrawals' => $shop->withdrawals()->whereBetween('withdrawal_date', $bounds)
                ->orderByDesc('withdrawal_date')->orderByDesc('id')->limit(10)->get()
                ->map(fn (Withdrawal $withdrawal) => [
                    'id' => $withdrawal->id,
                    'withdrawal_date' => $withdrawal->withdrawal_date->format('Y-m-d'),
                    'recipient' => $withdrawal->recipient,
                    'reason' => $withdrawal->reason,
                    'amount' => $withdrawal->amount,
                ]),
        ]);
    }

    public function edit(Shop $shop): Response
    {
        return Inertia::render('shops/Form', [
            'shop' => [
                'id' => $shop->id,
                'name' => $shop->name,
                'address' => $shop->address ?? '',
                'phone' => $shop->phone ?? '',
                'notes' => $shop->notes ?? '',
                'is_active' => (bool) $shop->is_active,
            ],
            'sellers' => $this->sellers(),
            'linked' => $shop->users()->pluck('users.id')->all(),
        ]);
    }

    public function update(Request $request, Shop $shop): RedirectResponse
    {
        $data = $this->validated($request);

        $shop->update($data);
        $shop->users()->sync($data['user_ids'] ?? []);

        return redirect()->route('shops.show', $shop)->with('success', "تم حفظ تعديلات المحل «{$shop->name}».");
    }

    public function toggle(Shop $shop): RedirectResponse
    {
        $shop->update(['is_active' => ! $shop->is_active]);

        return back()->with('success', $shop->is_active
            ? "تم تفعيل المحل «{$shop->name}»."
            : "تم تعطيل المحل «{$shop->name}». لن يظهر عند إنشاء فاتورة جديدة.");
    }

    public function destroy(Shop $shop): RedirectResponse
    {
        if ($shop->hasFinancialRecords()) {
            return back()->with('error', 'لا يمكن حذف هذا المحل لأن له فواتير أو مصاريف أو سحوبات. يمكنك تعطيله بدلاً من ذلك.');
        }

        $name = $shop->name;
        $shop->delete();

        return redirect()->route('shops.index')->with('success', "تم حذف المحل «{$name}».");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
            'user_ids' => ['array'],
            'user_ids.*' => ['integer', Rule::exists('users', 'id')],
        ], [], [
            'name' => 'اسم المحل',
            'address' => 'العنوان',
            'phone' => 'الهاتف',
            'notes' => 'الملاحظات',
            'user_ids' => 'البائعون',
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    /** @return Collection<int, array{id: int, name: string, username: string, is_active: bool}> */
    private function sellers(): Collection
    {
        return User::query()
            ->where('role', User::ROLE_SELLER)
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'is_active' => (bool) $user->is_active,
            ]);
    }
}
