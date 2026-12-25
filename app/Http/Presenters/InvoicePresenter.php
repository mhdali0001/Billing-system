<?php

namespace App\Http\Presenters;

use App\Models\Invoice;
use App\Models\InvoiceItem;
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
            'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
            'customer_name' => $invoice->customer_name,
            'total' => $invoice->total,
            'profit' => $invoice->profit,
            'cancelled' => $invoice->isCancelled(),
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
     * نسخة الزبون المطبوعة: بلا تكلفة ولا ربح.
     *
     * @return array<string, mixed>
     */
    public static function printable(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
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
            'items' => $invoice->items->map(fn (InvoiceItem $item) => [
                'product_name' => $item->product_name,
                'quantity' => rtrim(rtrim($amount($item->quantity), '0'), '.'),
                'unit_price' => $amount($item->unit_price),
                'unit_cost' => $amount($item->unit_cost),
            ])->all(),
        ];
    }
}
