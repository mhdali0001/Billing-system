<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Services\InstallmentService;
use App\Support\Digits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InstallmentController extends Controller
{
    public function __construct(private readonly InstallmentService $installments) {}

    /** فواتير التقسيط: المدير يرى الكل، والبائع فواتيره. */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $status = in_array($request->query('status'), ['overdue', 'paid'], true) ? $request->query('status') : 'open';
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $today = today()->toDateString();

        $query = Invoice::query()->counted()->with(['shop', 'seller'])
            ->where('payment_type', Invoice::PAYMENT_INSTALLMENT)
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id));

        match ($status) {
            'paid' => $query->whereColumn('paid', '>=', 'total')->orderByDesc('id'),
            'overdue' => $query->whereColumn('paid', '<', 'total')->where('next_due_date', '<', $today)->orderBy('next_due_date'),
            default => $query->whereColumn('paid', '<', 'total')->orderBy('next_due_date'),
        };

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($q) => $q->where('number', 'like', $like)
                ->orWhere('customer_name', 'like', $like)
                ->orWhere('customer_phone', 'like', $like));
        }

        return Inertia::render('installments/Index', [
            'invoices' => $query->paginate(25)->withQueryString()->through(fn (Invoice $invoice) => [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'customer_name' => $invoice->customer_name,
                'customer_phone' => $invoice->customer_phone,
                'shop' => $invoice->shop->name,
                'seller' => $invoice->seller->name,
                'total' => (float) $invoice->total,
                'paid' => (float) $invoice->paid,
                'remaining' => round((float) $invoice->total - (float) $invoice->paid, 2),
                'next_due' => $invoice->next_due_date?->toDateString(),
                'overdue' => $invoice->next_due_date !== null && $invoice->next_due_date->toDateString() < $today,
            ]),
            'filters' => ['status' => $status, 'q' => $search],
            'receivables' => $this->installments->receivables(userId: $user->isAdmin() ? null : $user->id),
        ]);
    }

    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('view', $invoice);

        $request->merge(['amount' => Digits::normalize($request->input('amount'))]);

        $rules = [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
        // البائع يحصّل بتاريخ اليوم فقط
        if ($request->user()->isAdmin()) {
            $rules['paid_on'] = ['nullable', 'date_format:Y-m-d', 'before_or_equal:today',
                'after_or_equal:'.$invoice->invoice_date->toDateString()];
        }

        $data = $request->validate($rules, [], ['amount' => 'المبلغ', 'note' => 'الملاحظة', 'paid_on' => 'تاريخ الدفعة']);

        $this->installments->pay(
            $invoice,
            (string) $data['amount'],
            $data['paid_on'] ?? today()->toDateString(),
            $data['note'] ?? null,
            $request->user(),
        );

        return back()->with('success', 'تم تسجيل الدفعة.');
    }

    public function destroy(InvoicePayment $payment): RedirectResponse
    {
        abort_if($payment->is_down_payment, 403, 'الدفعة الأولى تُعدَّل من تعديل الفاتورة.');

        $this->installments->deletePayment($payment);

        return back()->with('success', 'تم حذف الدفعة.');
    }
}
