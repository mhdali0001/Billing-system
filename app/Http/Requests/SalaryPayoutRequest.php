<?php

namespace App\Http\Requests;

use App\Support\Digits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** سحب من رصيد بائع، بالدولار أو بالليرة (مع سعر الصرف). المبلغ بعملة الرصيد المسحوب منه. */
class SalaryPayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => Digits::normalize($this->input('amount')),
            'exchange_rate' => Digits::normalize($this->input('exchange_rate')),
            'currency' => $this->input('currency') ?: 'USD',
        ]);
    }

    public function rules(): array
    {
        return [
            'currency' => ['required', Rule::in(['USD', 'SYP'])],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'exchange_rate' => ['exclude_unless:currency,SYP', 'required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['amount' => 'المبلغ', 'currency' => 'العملة', 'exchange_rate' => 'سعر الصرف', 'note' => 'الملاحظة'];
    }
}
