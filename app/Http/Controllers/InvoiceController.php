<?php

namespace App\Http\Controllers;

use App\Http\Presenters\InvoicePresenter;
use App\Http\Requests\InvoiceRequest;
use App\Models\Invoice;
use App\Models\Shop;
use App\Models\User;
use App\Services\InstallmentService;
use App\Services\InvoiceService;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function __construct(private readonly InvoiceService $service) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $range = DateRange::fromRequest($request, 'month');

        $query = Invoice::query()
            ->with(['shop', 'seller'])
            ->whereBetween('invoice_date', $range->bounds());

        if ($user->isAdmin()) {
            $query
                ->when($request->integer('shop_id'), fn ($q, $id) => $q->where('shop_id', $id))
                ->when($request->integer('user_id'), fn ($q, $id) => $q->where('user_id', $id));
        } else {
            $query->where('user_id', $user->id);
        }

        $status = $request->query('status');
        if (! in_array($status, [Invoice::STATUS_ACTIVE, Invoice::STATUS_CANCELLED], true)) {
            $status = '';
        }
        if ($status !== '') {
            $query->where('status', $status);
        }

        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($q) => $q
                ->where('number', 'like', $like)
                ->orWhere('verify_code', 'like', $like)
                ->orWhere('customer_name', 'like', $like)
                ->orWhere('customer_phone', 'like', $like)
                ->orWhereHas('items', fn ($items) => $items->where('product_name', 'like', $like)));
        }

        // عدد فواتير التقسيط يُحسب قبل فلتر طريقة الدفع، ليبقى ظاهراً على التبويب
        $installmentCount = (clone $query)->where('payment_type', Invoice::PAYMENT_INSTALLMENT)->count();

        $payment = $request->query('payment');
        if (! in_array($payment, [Invoice::PAYMENT_CASH, Invoice::PAYMENT_INSTALLMENT], true)) {
            $payment = '';
        }
        if ($payment !== '') {
            $query->where('payment_type', $payment);
        }

        $totals = (clone $query)
            ->counted()
            ->selectRaw('COUNT(*) as invoices_count, COALESCE(SUM(total), 0) as sales, COALESCE(SUM(profit), 0) as profit, COALESCE(SUM(paid), 0) as paid')
            ->toBase()
            ->first();

        $invoices = $query
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Invoice $invoice) => InvoicePresenter::row($invoice));

        return Inertia::render('invoices/Index', [
            'invoices' => $invoices,
            'totals' => [
                'invoices_count' => (int) $totals->invoices_count,
                'sales' => round((float) $totals->sales, 2),
                'profit' => round((float) $totals->profit, 2),
                'paid' => round((float) $totals->paid, 2),
                'remaining' => round((float) $totals->sales - (float) $totals->paid, 2),
            ],
            'installmentCount' => $installmentCount,
            'range' => $range->toArray(),
            'filters' => [
                'shop_id' => $user->isAdmin() && $request->integer('shop_id') ? (string) $request->integer('shop_id') : '',
                'user_id' => $user->isAdmin() && $request->integer('user_id') ? (string) $request->integer('user_id') : '',
                'status' => $status,
                'payment' => $payment,
                'q' => $search,
            ],
            'shops' => $user->isAdmin()
                ? Shop::query()->orderBy('name')->get(['id', 'name', 'is_active'])
                : [],
            'sellers' => $user->isAdmin()
                ? User::query()->orderBy('name')->get(['id', 'name'])
                : [],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $shops = $user->sellableShops();

        return Inertia::render('invoices/Create', [
            'invoice' => null,
            // العنوان والهاتف لطباعة الفاتورة المحفوظة على الجهاز بدون إنترنت (يظهران أصلاً في نسخة الزبون)
            'shops' => $shops->map(fn (Shop $shop) => [
                'id' => $shop->id,
                'name' => $shop->name,
                'address' => $shop->address,
                'phone' => $shop->phone,
            ])->values(),
            'sellers' => $user->isAdmin()
                ? $this->sellerOptions(User::query()->active()->orderBy('name')->get())
                : [],
            'productNames' => $this->service->productSuggestions(),
            // (object): قائمة فارغة تصل {} لا []
            'lastPrices' => (object) $this->service->lastPrices($user),
            'defaults' => [
                'shop_id' => $shops->count() === 1 ? $shops->first()->id : '',
                'user_id' => $user->id,
                'invoice_date' => today()->toDateString(),
            ],
        ]);
    }

    public function store(InvoiceRequest $request): RedirectResponse
    {
        $invoice = $this->service->create($request->invoiceData(), $request->user());

        // نفس الفاتورة أُرسلت مرة ثانية (ضغطتان، أو انقطع الاتصال قبل وصول الرد): لا تتكرر
        $message = $invoice->wasRecentlyCreated
            ? "تم حفظ الفاتورة رقم \u{2066}{$invoice->number}\u{2069}"
            : "هذه الفاتورة محفوظة من قبل برقم \u{2066}{$invoice->number}\u{2069}، ولم تُكرَّر.";

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', $message);
    }

    public function show(Request $request, Invoice $invoice): Response
    {
        Gate::authorize('view', $invoice);

        $invoice->load(['items', 'shop', 'seller', 'creator', 'canceller']);
        $user = $request->user();

        return Inertia::render('invoices/Show', [
            'invoice' => InvoicePresenter::detail($invoice),
            'plan' => $invoice->isInstallment() ? InvoicePresenter::plan($invoice, app(InstallmentService::class)) : null,
            'can' => [
                'update' => $user->can('update', $invoice),
                'cancel' => $user->can('cancel', $invoice),
                'restore' => $user->can('restore', $invoice),
            ],
        ]);
    }

    public function print(Request $request, Invoice $invoice): Response
    {
        Gate::authorize('view', $invoice);

        $invoice->load(['items', 'shop', 'seller']);

        return Inertia::render('invoices/Print', [
            'invoice' => InvoicePresenter::printable($invoice),
            'autoPrint' => $request->boolean('auto'),
        ]);
    }

    public function edit(Invoice $invoice): Response
    {
        Gate::authorize('update', $invoice);

        $invoice->load('items');

        $shops = Shop::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $invoice->shop_id))
            ->orderBy('name')
            ->get(['id', 'name']);

        $sellers = User::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $invoice->user_id))
            ->orderBy('name')
            ->get();

        return Inertia::render('invoices/Edit', [
            'invoice' => InvoicePresenter::form($invoice),
            'shops' => $shops,
            'sellers' => $this->sellerOptions($sellers),
            'productNames' => $this->service->productSuggestions(),
            'defaults' => null,
        ]);
    }

    public function update(InvoiceRequest $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('update', $invoice);

        $this->service->update($invoice, $request->invoiceData(), $request->user());

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', "تم تعديل الفاتورة رقم \u{2066}{$invoice->number}\u{2069}");
    }

    public function cancel(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('cancel', $invoice);

        $data = $request->validate([
            'cancel_reason' => ['nullable', 'string', 'max:255'],
        ], [], ['cancel_reason' => 'سبب الإلغاء']);

        $this->service->cancel($invoice, $request->user(), $data['cancel_reason'] ?? null);

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', "تم إلغاء الفاتورة رقم \u{2066}{$invoice->number}\u{2069}، ولن تدخل في الحسابات.");
    }

    public function restore(Invoice $invoice): RedirectResponse
    {
        Gate::authorize('restore', $invoice);

        $this->service->restore($invoice);

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', "تمت استعادة الفاتورة رقم \u{2066}{$invoice->number}\u{2069}.");
    }

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $users
     * @return array<int, array{id: int, name: string, role_label: string}>
     */
    private function sellerOptions($users): array
    {
        return $users->map(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'role_label' => $user->roleLabel(),
        ])->values()->all();
    }
}
