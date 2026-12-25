<?php

namespace App\Http\Controllers;

use App\Http\Requests\OfflineInvoiceRequest;
use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * مزامنة الفواتير المحفوظة على جهاز البائع بدون إنترنت (resources/js/lib/offline.js).
 * يرد بـ JSON لا بصفحات Inertia: المتصفح يرسل الفواتير المعلّقة واحدة واحدة في الخلفية.
 */
class OfflineInvoiceController extends Controller
{
    public function __construct(private readonly InvoiceService $service) {}

    /**
     * 201 فاتورة جديدة · 200 وصلت من قبل (لا تتكرر) · 422 بيانات مرفوضة · 401 الجلسة انتهت · 409 رمز لفاتورة مستخدم آخر.
     */
    public function store(Request $request): JsonResponse
    {
        // وصلت من قبل؟ (انقطع الاتصال بعد حفظها وقبل وصول الرد) نعيدها قبل التحقق من البيانات،
        // حتى لا يظنها المتصفح مرفوضة إن تغيّر شيء بعد حفظها (عُطّل المحل مثلاً).
        $clientUuid = $request->input('client_uuid');
        if (is_string($clientUuid) && Str::isUuid($clientUuid)
            && ($existing = $this->service->findByClientUuid($clientUuid, $request->user()))) {
            return $this->result($existing, 'duplicate');
        }

        // التحقق هنا لا في توقيع الدالة، حتى يسبقه فحص التكرار أعلاه
        $form = app(OfflineInvoiceRequest::class);
        $invoice = $this->service->create($form->invoiceData(), $request->user());

        return $this->result($invoice, $invoice->wasRecentlyCreated ? 'created' : 'duplicate');
    }

    /** فحص الاتصال والجلسة، ويجدّد رمز الحماية (XSRF-TOKEN) في الكوكيز قبل إعادة المحاولة. */
    public function ping(): Response
    {
        return response()->noContent();
    }

    private function result(Invoice $invoice, string $status): JsonResponse
    {
        return response()->json([
            'status' => $status,
            'invoice' => [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'url' => route('invoices.show', $invoice),
            ],
        ], $status === 'created' ? 201 : 200);
    }
}
