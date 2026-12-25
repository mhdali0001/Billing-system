<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Support\Digits;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * التحقق من فاتورة ورقية بقراءة الباركود أو كتابة رمزها. متاح لكل مستخدم مسجّل (قد يعود الزبون
 * إلى بائع آخر)، لذلك تظهر بيانات الورقة فقط: بلا تكلفة ولا ربح ولا هاتف.
 */
class VerifyInvoiceController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $raw = $request->query('code');
        $code = is_string($raw) ? preg_replace('/\D/', '', (string) Digits::normalize($raw)) : '';

        $invoice = $code === '' ? null
            : Invoice::query()->with(['items', 'shop', 'seller'])->where('verify_code', $code)->first();

        return Inertia::render('invoices/Verify', [
            'code' => $code,
            'invoice' => $invoice ? [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
                'shop' => $invoice->shop->name,
                'seller' => $invoice->seller->name,
                'customer_name' => $invoice->customer_name,
                'total' => (float) $invoice->total,
                'cancelled' => $invoice->isCancelled(),
                'items' => $invoice->items->map(fn (InvoiceItem $item) => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'quantity' => Money::quantity($item->quantity),
                    'line_total' => (float) $item->line_total,
                ])->all(),
                'can_view' => $request->user()->can('view', $invoice),
            ] : null,
        ]);
    }
}
