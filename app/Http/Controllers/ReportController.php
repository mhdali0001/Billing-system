<?php

namespace App\Http\Controllers;

use App\Http\Presenters\ReportPresenter;
use App\Models\Shop;
use App\Services\FinanceReport;
use App\Services\InstallmentService;
use App\Support\DateRange;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __invoke(Request $request, FinanceReport $report): Response
    {
        $range = DateRange::fromRequest($request, 'month');
        $shopId = $request->integer('shop_id') ?: null;

        return Inertia::render('reports/Index', [
            'range' => $range->toArray(),
            'shopId' => $shopId,
            'shops' => Shop::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'summary' => $report->summary($range, $shopId),
            'receivables' => app(InstallmentService::class)->receivables($shopId),
            'byShop' => ReportPresenter::byShop($report->byShop($range)),
            'sellers' => ReportPresenter::bySeller($report->bySeller($range, $shopId)),
            'products' => $report->topProducts($range, $shopId)->map(fn ($row) => [
                'product_name' => $row->product_name,
                'quantity' => (float) $row->quantity,
                'sales' => round((float) $row->sales, 2),
                'profit' => round((float) $row->profit, 2),
            ])->values(),
            'categories' => $report->expensesByCategory($range, $shopId)->values(),
        ]);
    }
}
