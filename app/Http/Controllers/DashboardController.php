<?php

namespace App\Http\Controllers;

use App\Http\Presenters\InvoicePresenter;
use App\Http\Presenters\ReportPresenter;
use App\Models\Invoice;
use App\Models\Shop;
use App\Services\FinanceReport;
use App\Services\InstallmentService;
use App\Support\DateRange;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, FinanceReport $report): Response
    {
        $range = DateRange::fromRequest($request, 'month');
        $shopId = $request->integer('shop_id') ?: null;

        // الرسم لا يعرض أياماً/أشهراً لم تأتِ بعد (حتى لا تبدو كأيام بلا مبيعات)
        $timeline = $report->timeline($range, $shopId);
        $nowKey = now()->format($timeline['unit'] === 'month' ? 'Y-m' : 'Y-m-d');

        return Inertia::render('Dashboard', [
            'range' => $range->toArray(),
            'shopId' => $shopId,
            'shops' => Shop::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'summary' => $report->summary($range, $shopId),
            'receivables' => app(InstallmentService::class)->receivables($shopId),
            'today' => $report->summary(DateRange::forPeriod('today'), $shopId),
            'timeline' => [
                'unit' => $timeline['unit'],
                'points' => $timeline['points']->filter(fn ($point) => $point['key'] <= $nowKey)->values(),
            ],
            'byShop' => $shopId ? null : ReportPresenter::byShop($report->byShop($range)),
            'latest' => Invoice::query()
                ->with(['shop', 'seller'])
                ->when($shopId, fn ($q) => $q->where('shop_id', $shopId))
                ->orderByDesc('id')
                ->limit(6)
                ->get()
                ->map(fn (Invoice $invoice) => InvoicePresenter::row($invoice)),
        ]);
    }
}
