<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Shop;
use App\Models\User;
use App\Support\DateRange;
use App\Support\Digits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * المصاريف.
 * المدير: كل المصاريف (للمحلات أو عامة)، ويعدّل ويحذف.
 * البائع: يسجّل مصاريف محلاته الفعّالة بتاريخ اليوم، ويرى ما سجّله هو فقط. التعديل والحذف للمدير.
 */
class ExpenseController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $isAdmin = $user->isAdmin();
        $range = DateRange::fromRequest($request, 'month');

        $query = Expense::query()
            ->with(['shop', 'category', 'creator'])
            ->whereBetween('expense_date', $range->bounds())
            ->when(! $isAdmin, fn ($q) => $q->where('created_by', $user->id));

        $shopFilter = is_string($request->query('shop_id')) ? $request->query('shop_id') : '';
        if (! $isAdmin && $shopFilter === 'general') {
            $shopFilter = '';
        }
        if ($shopFilter === 'general') {
            $query->whereNull('shop_id');
        } elseif (ctype_digit($shopFilter)) {
            $query->where('shop_id', (int) $shopFilter);
        }

        // التوزيع حسب النوع يُحسب قبل فلتر النوع، حتى تبقى بقية الأنواع ظاهرة للتنقل بينها
        $sums = (clone $query)->reorder()->toBase()
            ->selectRaw('expense_category_id, SUM(amount) as total, COUNT(*) as records')
            ->groupBy('expense_category_id')->get();
        $names = ExpenseCategory::query()->pluck('name', 'id');
        $breakdown = $sums->map(fn (object $row) => [
            'id' => (int) $row->expense_category_id,
            'name' => $names[$row->expense_category_id] ?? '—',
            'total' => round((float) $row->total, 2),
            'records' => (int) $row->records,
        ])->sortByDesc('total')->values();

        $query->when($request->integer('category_id'), fn ($q, $id) => $q->where('expense_category_id', $id));

        $total = (float) (clone $query)->sum('amount');

        $expenses = $query->orderByDesc('expense_date')->orderByDesc('id')->paginate(25)->withQueryString()
            ->through(fn (Expense $expense) => [
                'id' => $expense->id,
                'expense_date' => $expense->expense_date->format('Y-m-d'),
                'shop' => $expense->shop?->name,
                'category' => $expense->category->name,
                'description' => $expense->description,
                'amount' => $expense->amount,
                'recorded_by' => $isAdmin ? $expense->creator?->name : null,
                'by_seller' => $isAdmin && $expense->creator?->isSeller(),
            ]);

        return Inertia::render('expenses/Index', [
            'expenses' => $expenses,
            'total' => round($total, 2),
            'breakdown' => $breakdown,
            'range' => $range->toArray(),
            'filters' => [
                'shop_id' => $shopFilter === 'general' || ctype_digit($shopFilter) ? $shopFilter : '',
                'category_id' => $request->integer('category_id') ? (string) $request->integer('category_id') : '',
            ],
            'shops' => $isAdmin
                ? Shop::query()->orderBy('name')->get(['id', 'name', 'is_active'])
                : $user->shops()->orderBy('shops.name')->get(['shops.id', 'shops.name', 'shops.is_active'])
                    ->map(fn (Shop $shop) => $shop->only(['id', 'name', 'is_active']))->values(),
            'categories' => ExpenseCategory::query()->orderBy('name')->get(['id', 'name']),
            'canManage' => $isAdmin,
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $shops = $user->isAdmin()
            ? Shop::query()->active()->orderBy('name')->get(['id', 'name'])
            : $user->sellableShops();

        $shopId = $request->integer('shop_id');
        if (! $shops->contains('id', $shopId)) {
            // البائع بمحل واحد: يُختار تلقائياً
            $shopId = ! $user->isAdmin() && $shops->count() === 1 ? $shops->first()->id : '';
        }

        return Inertia::render('expenses/Form', [
            'expense' => null,
            'defaults' => [
                'shop_id' => $shopId,
                'expense_date' => today()->toDateString(),
            ],
            'shops' => $shops->map(fn (Shop $shop) => ['id' => $shop->id, 'name' => $shop->name])->values(),
            'categories' => ExpenseCategory::query()->orderBy('name')->get(['id', 'name']),
            'canManage' => $user->isAdmin(),
            ...$this->recentActivity($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $user->isAdmin() ? $this->validated($request) : $this->validatedForSeller($request);
        $data['created_by'] = $user->id;

        Expense::create($data);

        // «حفظ وإضافة آخر»: يبقى في النموذج بنفس المحل
        $next = $request->boolean('add_another')
            ? redirect()->route('expenses.create', array_filter(['shop_id' => $data['shop_id']]))
            : redirect()->route('expenses.index');

        return $next->with('success', 'تم تسجيل المصروف.');
    }

    /**
     * ما يعرضه نموذج الإضافة بجانب الحقول: آخر المصاريف ومجموع الشهر واقتراحات الوصف.
     * البائع يرى ما سجّله هو فقط.
     *
     * @return array<string, mixed>
     */
    private function recentActivity(User $user): array
    {
        $own = fn () => Expense::query()->when(! $user->isAdmin(), fn ($q) => $q->where('created_by', $user->id));

        return [
            'recent' => $own()->with(['shop', 'category'])->orderByDesc('id')->limit(5)->get()
                ->map(fn (Expense $expense) => [
                    'id' => $expense->id,
                    'expense_date' => $expense->expense_date->format('Y-m-d'),
                    'shop' => $expense->shop?->name,
                    'category' => $expense->category->name,
                    'description' => $expense->description,
                    'amount' => $expense->amount,
                ]),
            'monthTotal' => round((float) $own()->whereBetween('expense_date', DateRange::forPeriod('month')->bounds())->sum('amount'), 2),
            'descriptions' => $own()->whereNotNull('description')->orderByDesc('id')->limit(200)
                ->pluck('description')->unique()->take(30)->values(),
        ];
    }

    public function edit(Expense $expense): Response
    {
        return Inertia::render('expenses/Form', [
            'expense' => [
                'id' => $expense->id,
                'shop_id' => $expense->shop_id ?? '',
                'expense_category_id' => $expense->expense_category_id,
                'amount' => (string) (float) $expense->amount,
                'expense_date' => $expense->expense_date->format('Y-m-d'),
                'description' => $expense->description ?? '',
            ],
            'defaults' => null,
            'shops' => Shop::query()
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $expense->shop_id))
                ->orderBy('name')->get(['id', 'name']),
            'categories' => ExpenseCategory::query()->orderBy('name')->get(['id', 'name']),
            'canManage' => true,
        ]);
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $expense->update($this->validated($request));

        return redirect()->route('expenses.index')->with('success', 'تم حفظ تعديلات المصروف.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $expense->delete();

        return back()->with('success', 'تم حذف المصروف.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $request->merge(['amount' => Digits::normalize($request->input('amount'))]);

        $data = $request->validate([
            'shop_id' => ['nullable', 'integer', Rule::exists('shops', 'id')],
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [], [
            'shop_id' => 'المحل',
            'expense_category_id' => 'نوع المصروف',
            'amount' => 'المبلغ',
            'expense_date' => 'التاريخ',
            'description' => 'الوصف',
        ]);

        $data['shop_id'] = $data['shop_id'] ?? null;

        return $data;
    }

    /**
     * البائع: محل من محلاته الفعّالة (لا مصاريف عامة)، والتاريخ دائماً اليوم.
     *
     * @return array<string, mixed>
     */
    private function validatedForSeller(Request $request): array
    {
        $request->merge(['amount' => Digits::normalize($request->input('amount'))]);

        $data = $request->validate([
            'shop_id' => ['required', 'integer', Rule::in($request->user()->sellableShops()->pluck('id')->all())],
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'shop_id.required' => 'اختر المحل.',
            'shop_id.in' => 'اختر محلاً من محلاتك.',
        ], [
            'shop_id' => 'المحل',
            'expense_category_id' => 'نوع المصروف',
            'amount' => 'المبلغ',
            'description' => 'الوصف',
        ]);

        $data['expense_date'] = today()->toDateString();

        return $data;
    }
}
