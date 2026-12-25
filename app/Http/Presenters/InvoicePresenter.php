<?php

namespace App\Http\Presenters;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Services\InstallmentService;
use App\Support\Money;

/**
 * يحوّل الفواتير إلى مصفوفات لصفحات Vue.
 *
 * كل ما يُرسل لـ Inertia يصل كاملاً إلى المتصفح (حتى ما لا يُعرض)، لذلك تُختار الحقول هنا صراحةً:
 * نسخة الطباعة (printable) لا تحمل التكلفة ولا الربح إطلاقاً.
 */
final class InvoicePresenter
{
    /**
     * سطر في القوائم (الفواتير، لوحة التحكم، المحل، ملخص البائع).
     *
     * @return array<string, mixed>
     */
    public static function row(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'verify_code' => $invoice->verify_code,
            'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
            'customer_name' => $invoice->customer_name,
            'total' => $invoice->total,
            'profit' => $invoice->profit,
            'cancelled' => $invoice->isCancelled(),
            'installment' => $invoice->isInstallment(),
            'remaining' => round((float) $invoice->total - (float) $invoice->paid, 2),
            'paid' => (float) $invoice->paid,
            'next_due' => $invoice->next_due_date?->toDateString(),
            'shop' => $invoice->relationLoaded('shop') ? $invoice->shop?->name : null,
            'seller' => $invoice->relationLoaded('seller') ? $invoice->seller?->name : null,
        ];
    }

    /**
     * صفحة الفاتورة الداخلية (للبائع صاحبها وللمدير): تشمل التكلفة والربح.
     *
     * @return array<string, mixed>
     */
    public static function detail(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'verify_code' => $invoice->verify_code,
            'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
            'shop' => $invoice->shop->name,
            'seller' => $invoice->seller->name,
            'customer_name' => $invoice->customer_name,
            'customer_phone' => $invoice->customer_phone,
            'notes' => $invoice->notes,
            'subtotal' => $invoice->subtotal,
            'discount' => $invoice->discount,
            'total' => $invoice->total,
            'total_cost' => $invoice->total_cost,
            'profit' => $invoice->profit,
            // عمولة البائع محسوبة بنسبته وقت إنشاء الفاتورة
            'commission_rate' => (float) $invoice->commission_rate,
            'commission' => $invoice->commission,
            'cancelled' => $invoice->isCancelled(),
            'cancelled_by' => $invoice->canceller?->name,
            'cancelled_at' => $invoice->cancelled_at?->format('Y-m-d H:i'),
            'cancel_reason' => $invoice->cancel_reason,
            'created_by' => $invoice->creator?->name,
            'created_at' => $invoice->created_at->format('Y-m-d H:i'),
            // أُدخلت على الجهاز بدون إنترنت في هذا الوقت، ووصلت للخادم في created_at
            'offline_created_at' => $invoice->offline_created_at?->format('Y-m-d H:i'),
            'updated_at' => $invoice->updated_at->gt($invoice->created_at->addSecond())
                ? $invoice->updated_at->format('Y-m-d H:i')
                : null,
            'items' => $invoice->items->map(fn (InvoiceItem $item) => [
                'id' => $item->id,
                'product_name' => $item->product_name,
                'quantity' => Money::quantity($item->quantity),
                'unit_price' => $item->unit_price,
                'unit_cost' => $item->unit_cost,
                'line_total' => $item->line_total,
                'line_profit' => $item->lineProfit(),
            ])->all(),
        ];
    }

    /**
     * خطة الأقساط والدفعات (بلا تكلفة ولا ربح، فتصلح لنسخة الزبون أيضاً).
     *
     * @return array<string, mixed>
     */
    public static function plan(Invoice $invoice, InstallmentService $installments): array
    {
        return [
            'frequency' => InstallmentService::FREQUENCIES[$invoice->installment_frequency] ?? '',
            'paid' => (float) $invoice->paid,
            'remaining' => round((float) $invoice->total - (float) $invoice->paid, 2),
            'installments' => array_map(fn (array $row) => [
                'sequence' => $row['sequence'],
                'due_date' => $row['due_date'],
                'amount' => $row['cents'] / 100,
                'paid' => $row['paid_cents'] / 100,
                'status' => $row['status'],
            ], $installments->allocation($invoice)),
            'payments' => $invoice->payments()->with('receiver')->get()->map(fn (InvoicePayment $payment) => [
                'id' => $payment->id,
                'paid_on' => $payment->paid_on->toDateString(),
                'amount' => (float) $payment->amount,
                'down' => $payment->is_down_payment,
                'note' => $payment->note,
                'by' => $payment->receiver->name,
            ])->all(),
        ];
    }

    /**
     * نسخة الزبون المطبوعة: بلا تكلفة ولا ربح.
     *
     * @return array<string, mixed>
     */
    public static function printable(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'verify_code' => $invoice->verify_code,
            'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
            'cancelled' => $invoice->isCancelled(),
            'shop' => [
                'name' => $invoice->shop->name,
                'address' => $invoice->shop->address,
                'phone' => $invoice->shop->phone,
            ],
            'seller' => $invoice->seller->name,
            'customer_name' => $invoice->customer_name,
            'customer_phone' => $invoice->customer_phone,
            'notes' => $invoice->notes,
            'subtotal' => $invoice->subtotal,
            'discount' => $invoice->discount,
            'total' => $invoice->total,
            'plan' => $invoice->isInstallment() ? self::plan($invoice, app(InstallmentService::class)) : null,
            'items' => $invoice->items->map(fn (InvoiceItem $item) => [
                'id' => $item->id,
                'product_name' => $item->product_name,
                'quantity' => Money::quantity($item->quantity),
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
            ])->all(),
        ];
    }

    /**
     * قيم نموذج التعديل: المبالغ بخانتين (8.40) والكمية بلا أصفار زائدة (1.5).
     *
     * @return array<string, mixed>
     */
    public static function form(Invoice $invoice): array
    {
        $amount = fn ($value) => number_format((float) $value, 2, '.', '');

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'cancelled' => $invoice->isCancelled(),
            'shop_id' => $invoice->shop_id,
            'user_id' => $invoice->user_id,
            'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
            'customer_name' => $invoice->customer_name ?? '',
            'customer_phone' => $invoice->customer_phone ?? '',
            'discount' => (float) $invoice->discount > 0 ? $amount($invoice->discount) : '',
            'notes' => $invoice->notes ?? '',
            'payment_type' => $invoice->payment_type,
            'down_payment' => ($down = (float) $invoice->payments()->where('is_down_payment', true)->sum('amount')) > 0 ? $amount($down) : '',
            'installments_count' => $invoice->installments_count ? (string) $invoice->installments_count : '',
            'installment_frequency' => $invoice->installment_frequency ?? 'monthly',
            'first_due_date' => $invoice->first_due_date?->toDateString() ?? '',
            'items' => $invoice->items->map(fn (InvoiceItem $item) => [
                'product_name' => $item->product_name,
                'quantity' => rtrim(rtrim($amount($item->quantity), '0'), '.'),
                'unit_price' => $amount($item->unit_price),
                'unit_cost' => $amount($item->unit_cost),
            ])->all(),
        ];
    }
}
