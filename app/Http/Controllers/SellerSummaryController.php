<?php

namespace App\Http\Controllers;

use App\Http\Presenters\InvoicePresenter;
use App\Models\Invoice;
use App\Services\FinanceReport;
use App\Services\SalaryService;
use App\Support\DateRange;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SellerSummaryController extends Controller
{
    public function __invoke(Request $request, FinanceReport $report, SalaryService $salaries): Response
    {
        $user = $request->user();

        $salaries->accrue($user);

        return Inertia::render('seller/Summary', [
            'today' => $report->sellerSummary($user, DateRange::forPeriod('today')),
            'month' => $report->sellerSummary($user, DateRange::forPeriod('month')),
            'lastMonth' => $report->sellerSummary($user, DateRange::forPeriod('last_month')),
            'balance' => $salaries->balance($user)['balance'],
            'balanceSyp' => $salaries->balance($user)['balance_syp'],
            'commissionRate' => (float) $user->commission_rate,
            'shops' => $user->shops()->orderBy('name')->pluck('name'),
            'latest' => $user->invoices()->with('shop')->orderByDesc('id')->limit(10)->get()
                ->map(fn (Invoice $invoice) => InvoicePresenter::row($invoice)),
        ]);
    }
}
