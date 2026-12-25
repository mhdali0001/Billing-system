<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Support\Digits;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class InvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        // تجاهل الأسطر التي لم يُكتب فيها اسم ولا سعر ولا تكلفة
        // (السطر الجديد يأتي بكمية 1 افتراضياً، فالكمية وحدها لا تجعله سطراً حقيقياً)
        $filled = fn ($v) => is_scalar($v) ? trim((string) $v) !== '' : $v !== null;
        $items = collect($this->input('items', []))
            ->filter(fn ($item) => is_array($item)
                && collect($item)->only(['product_name', 'unit_price', 'unit_cost'])->filter($filled)->isNotEmpty())
            ->map(fn (array $item) => array_merge($item, [
                'quantity' => Digits::normalize($item['quantity'] ?? null),
                'unit_price' => Digits::normalize($item['unit_price'] ?? null),
                'unit_cost' => Digits::normalize($item['unit_cost'] ?? null),
            ]))
            ->values()
            ->all();

        $this->merge([
            'items' => $items,
            'discount' => Digits::normalize($this->input('discount')),
        ]);
    }

    public function rules(): array
    {
        $user = $this->user();
        /** @var Invoice|null $invoice */
        $invoice = $this->route('invoice');

        $shopIds = $user->sellableShops()->pluck('id');
        if ($invoice) {
            $shopIds->push($invoice->shop_id);
        }

        $rules = [
            'shop_id' => ['required', 'integer', Rule::in($shopIds->all())],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'discount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // رمز الفاتورة الجديدة من المتصفح: يمنع تكرارها إذا أُرسلت مرتين (لا معنى له في التعديل)
            'client_uuid' => ['nullable', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_name' => ['required', 'string', 'max:150'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000'],
            'items.*.unit_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'items.*.unit_cost' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
        ];

        if ($user->isAdmin()) {
            $rules['user_id'] = ['required', 'integer', Rule::exists('users', 'id')];
            $rules['invoice_date'] = ['required', 'date_format:Y-m-d', 'before_or_equal:today'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $calc = app(InvoiceService::class)->calculate($this->input('items', []));

                // أعمدة المبالغ DECIMAL(12,2): أكبر قيمة 9,999,999,999.99
                $limit = 999_999_999_999;
                if (Money::toCents($calc['subtotal']) > $limit || Money::toCents($calc['total_cost']) > $limit) {
                    $validator->errors()->add('items', 'مجموع الفاتورة أو تكلفتها أكبر من الحد المسموح. تأكد من الكميات والأسعار.');

                    return;
                }

                if (Money::toCents($this->input('discount')) > Money::toCents($calc['subtotal'])) {
                    $validator->errors()->add('discount', 'الخصم لا يمكن أن يكون أكبر من مجموع الفاتورة.');
                }
            },
        ];
    }

    /**
     * البيانات الجاهزة لخدمة الفواتير. البائع لا يختار البائع ولا التاريخ.
     *
     * @return array<string, mixed>
     */
    public function invoiceData(): array
    {
        $data = $this->validated();

        if (! $this->user()->isAdmin()) {
            /** @var Invoice|null $invoice */
            $invoice = $this->route('invoice');
            $data['user_id'] = $invoice?->user_id ?? $this->user()->id;
            $data['invoice_date'] = $invoice?->invoice_date?->toDateString() ?? today()->toDateString();
        }

        return $data;
    }

    public function attributes(): array
    {
        return [
            'shop_id' => 'المحل',
            'user_id' => 'البائع',
            'invoice_date' => 'تاريخ الفاتورة',
            'customer_name' => 'اسم الزبون',
            'customer_phone' => 'هاتف الزبون',
            'discount' => 'الخصم',
            'notes' => 'الملاحظات',
            'client_uuid' => 'رمز الفاتورة',
            'items' => 'المنتجات',
            'items.*.product_name' => 'اسم المنتج',
            'items.*.quantity' => 'الكمية',
            'items.*.unit_price' => 'السعر',
            'items.*.unit_cost' => 'التكلفة',
        ];
    }

    public function messages(): array
    {
        return [
            'shop_id.in' => 'اختر محلاً من المحلات المتاحة لك.',
            'items.required' => 'أضف منتجاً واحداً على الأقل.',
            'items.min' => 'أضف منتجاً واحداً على الأقل.',
            'items.*.quantity.gt' => 'الكمية يجب أن تكون أكبر من صفر.',
        ];
    }
}
