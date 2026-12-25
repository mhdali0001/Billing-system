<?php

namespace App\Http\Requests;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * فاتورة حُفظت على جهاز البائع بدون إنترنت وتُرسل الآن. نفس قواعد الفاتورة العادية، وفوقها:
 * - client_uuid إجباري (يمنع تكرار الفاتورة إذا وصلت مرتين).
 * - offline_created_at: وقت إدخالها على الجهاز. تاريخ فاتورة البائع يُؤخذ منه، لا من يوم الإرسال،
 *   حتى تُحسب البيعة في يومها الحقيقي.
 */
class OfflineInvoiceRequest extends InvoiceRequest
{
    /** أقدم وقت إدخال يُقبل كما هو. ما قبله (أو بعد الآن) يعني أن ساعة الجهاز خاطئة، فيُعتمد وقت الإرسال. */
    public const MAX_AGE_DAYS = 30;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'client_uuid' => ['required', 'uuid'],
            // لا يُرفض أبداً بسببه: ساعة جهاز خاطئة لا يجوز أن تمنع إرسال بيعة حقيقية
            'offline_created_at' => ['nullable', 'string', 'max:40'],
        ];
    }

    protected function saleDate(): string
    {
        return $this->user()->isAdmin() ? parent::saleDate() : $this->enteredAt()->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    public function invoiceData(): array
    {
        $data = parent::invoiceData();
        $enteredAt = $this->enteredAt();

        // المدير يختار التاريخ بنفسه في النموذج؛ البائع لا يختاره فيُؤخذ من وقت الإدخال
        if (! $this->user()->isAdmin()) {
            $data['invoice_date'] = $enteredAt->toDateString();
        }

        $data['offline_created_at'] = $enteredAt;

        return $data;
    }

    /** وقت إدخال الفاتورة على الجهاز بتوقيت التطبيق (دمشق)، ضمن آخر MAX_AGE_DAYS يوماً وليس بعد الآن. */
    public function enteredAt(): Carbon
    {
        $now = now();

        try {
            $at = Carbon::parse((string) $this->input('offline_created_at'))->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return $now;
        }

        if ($at->gt($now) || $at->lt($now->copy()->subDays(self::MAX_AGE_DAYS))) {
            return $now;
        }

        return $at;
    }
}
