<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\SalaryEntry;
use App\Models\SalaryPayout;
use App\Models\Shop;
use App\Models\User;
use App\Models\Withdrawal;
use App\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * الحسابات المالية:
 *   المبيعات          = مجموع الفواتير غير الملغاة
 *   الربح الإجمالي    = المبيعات − تكلفة البضاعة
 *   صافي الربح        = الربح الإجمالي − عمولات البائعين − الرواتب − المصاريف
 *   (الرواتب غير مرتبطة بمحل، فتدخل في الأرقام العامة فقط)
 *   (عمولة كل فاتورة محفوظة فيها: نسبة البائع وقت إنشائها × ربحها)
 *   الرصيد بعد السحب  = صافي الربح − السحوبات
 */
class FinanceReport
{
    /**
     * @return array{invoices_count: int, sales: float, cost: float, gross_profit: float, commissions: float, salaries: float, discounts: float, expenses: float, net_profit: float, withdrawals: float, balance: float}
     */
    public function summary(DateRange $range, ?int $shopId = null): array
    {
        $bounds = $range->bounds();

        $sales = Invoice::query()
            ->counted()
            ->whereBetween('invoice_date', $bounds)
            ->when($shopId, fn ($q) => $q->where('shop_id', $shopId))
            ->selectRaw('COUNT(*) as invoices_count')
            ->selectRaw('COALESCE(SUM(total), 0) as sales')
            ->selectRaw('COALESCE(SUM(total_cost), 0) as cost')
            ->selectRaw('COALESCE(SUM(profit), 0) as gross_profit')
            ->selectRaw('COALESCE(SUM(commission), 0) as commissions')
            ->selectRaw('COALESCE(SUM(discount), 0) as discounts')
            ->toBase()
            ->first();

        $expenses = (float) Expense::query()
            ->whereBetween('expense_date', $bounds)
            ->when($shopId, fn ($q) => $q->where('shop_id', $shopId))
            ->sum('amount');

        $withdrawals = (float) Withdrawal::query()
            ->whereBetween('withdrawal_date', $bounds)
            ->when($shopId, fn ($q) => $q->where('shop_id', $shopId))
            ->sum('amount');

        $salaries = $shopId ? 0.0 : $this->salariesTotal($bounds);

        return $this->compose(
            (int) $sales->invoices_count,
            (float) $sales->sales,
            (float) $sales->cost,
            (float) $sales->gross_profit,
            (float) $sales->commissions,
            $expenses,
            $withdrawals,
            (float) $sales->discounts,
            $salaries,
        );
    }

    /**
     * أرباح كل محل خلال الفترة، مع المصاريف العامة غير المرتبطة بمحل.
     *
     * @return array{rows: Collection<int, array<string, mixed>>, general_expenses: float, salaries: float}
     */
    public function byShop(DateRange $range): array
    {
        $bounds = $range->bounds();

        $invoices = Invoice::query()
            ->counted()
            ->whereBetween('invoice_date', $bounds)
            ->groupBy('shop_id')
            ->select('shop_id')
            ->selectRaw('COUNT(*) as invoices_count, SUM(total) as sales, SUM(total_cost) as cost, SUM(profit) as gross_profit, SUM(commission) as commissions')
            ->toBase()
            ->get()
            ->keyBy('shop_id');

        $expenses = Expense::query()
            ->whereBetween('expense_date', $bounds)
            ->whereNotNull('shop_id')
            ->groupBy('shop_id')
            ->selectRaw('shop_id, SUM(amount) as total')
            ->toBase()
            ->pluck('total', 'shop_id');

        $withdrawals = Withdrawal::query()
            ->whereBetween('withdrawal_date', $bounds)
            ->groupBy('shop_id')
            ->selectRaw('shop_id, SUM(amount) as total')
            ->toBase()
            ->pluck('total', 'shop_id');

        $rows = Shop::query()
            ->orderBy('name')
            ->get()
            ->map(function (Shop $shop) use ($invoices, $expenses, $withdrawals) {
                $inv = $invoices->get($shop->id);

                return ['shop' => $shop] + $this->compose(
                    (int) ($inv->invoices_count ?? 0),
                    (float) ($inv->sales ?? 0),
                    (float) ($inv->cost ?? 0),
                    (float) ($inv->gross_profit ?? 0),
                    (float) ($inv->commissions ?? 0),
                    (float) ($expenses->get($shop->id) ?? 0),
                    (float) ($withdrawals->get($shop->id) ?? 0),
                );
            })
            // المحلات المعطلة تظهر فقط إن كان لها حركة في الفترة
            ->filter(fn (array $row) => $row['shop']->is_active
                || $row['invoices_count'] > 0 || $row['expenses'] > 0 || $row['withdrawals'] > 0)
            ->values();

        $general = (float) Expense::query()
            ->whereBetween('expense_date', $bounds)
            ->whereNull('shop_id')
            ->sum('amount');

        return [
            'rows' => $rows,
            'general_expenses' => round($general, 2),
            'salaries' => round($this->salariesTotal($bounds), 2),
        ];
    }

    /**
     * أداء البائعين.
     *
     * @return Collection<int, array{user: User|null, invoices_count: int, sales: float, profit: float, commission: float}>
     */
    public function bySeller(DateRange $range, ?int $shopId = null): Collection
    {
        $rows = Invoice::query()
            ->counted()
            ->whereBetween('invoice_date', $range->bounds())
            ->when($shopId, fn ($q) => $q->where('shop_id', $shopId))
            ->groupBy('user_id')
            ->selectRaw('user_id, COUNT(*) as invoices_count, SUM(total) as sales, SUM(profit) as profit, SUM(commission) as commission')
            ->orderByDesc('sales')
            ->toBase()
            ->get();

        $users = User::query()->whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');

        return $rows->map(fn ($row) => [
            'user' => $users->get($row->user_id),
            'invoices_count' => (int) $row->invoices_count,
            'sales' => round((float) $row->sales, 2),
            'profit' => round((float) $row->profit, 2),
            'commission' => round((float) $row->commission, 2),
        ]);
    }

    /**
     * المنتجات الأكثر مبيعاً (حسب الاسم المكتوب في الفاتورة). الأرقام قبل خصم الفاتورة.
     *
     * @return Collection<int, object>
     */
    public function topProducts(DateRange $range, ?int $shopId = null, int $limit = 15): Collection
    {
        return InvoiceItem::query()
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.status', Invoice::STATUS_ACTIVE)
            ->whereBetween('invoices.invoice_date', $range->bounds())
            ->when($shopId, fn ($q) => $q->where('invoices.shop_id', $shopId))
            ->groupBy('invoice_items.product_name')
            ->select('invoice_items.product_name')
            ->selectRaw('SUM(invoice_items.quantity) as quantity')
            ->selectRaw('SUM(invoice_items.line_total) as sales')
            ->selectRaw('SUM(invoice_items.line_total - invoice_items.line_cost) as profit')
            ->orderByDesc('sales')
            ->limit($limit)
            ->toBase()
            ->get();
    }

    /**
     * المصاريف حسب النوع.
     *
     * @return Collection<int, array{name: string, total: float}>
     */
    public function expensesByCategory(DateRange $range, ?int $shopId = null): Collection
    {
        $totals = Expense::query()
            ->whereBetween('expense_date', $range->bounds())
            ->when($shopId, fn ($q) => $q->where('shop_id', $shopId))
            ->groupBy('expense_category_id')
            ->selectRaw('expense_category_id, SUM(amount) as total')
            ->toBase()
            ->get();

        $names = ExpenseCategory::query()->whereIn('id', $totals->pluck('expense_category_id'))->pluck('name', 'id');

        return $totals
            ->map(fn ($row) => [
                'name' => $names->get($row->expense_category_id, '—'),
                'total' => round((float) $row->total, 2),
            ])
            ->sortByDesc('total')
            ->values();
    }

    /**
     * المبيعات والربح لكل يوم (أو لكل شهر إذا كانت الفترة طويلة).
     *
     * @return array{unit: string, points: Collection<int, array{key: string, label: string, sales: float, profit: float}>}
     */
    public function timeline(DateRange $range, ?int $shopId = null): array
    {
        $from = $range->from;

        if ($range->period === 'all') {
            $first = Invoice::query()->counted()->min('invoice_date');
            $from = $first ? CarbonImmutable::parse($first)->startOfMonth() : $range->to->startOfMonth();
        }

        $monthly = $from->diffInDays($range->to) > 62;
        $driver = DB::connection()->getDriverName();

        $keyExpr = match (true) {
            $monthly && $driver === 'sqlite' => "strftime('%Y-%m', invoice_date)",
            $monthly => "DATE_FORMAT(invoice_date, '%Y-%m')",
            $driver === 'sqlite' => "strftime('%Y-%m-%d', invoice_date)",
            default => "DATE_FORMAT(invoice_date, '%Y-%m-%d')",
        };

        $data = Invoice::query()
            ->counted()
            ->whereBetween('invoice_date', [$from->startOfDay()->toDateTimeString(), $range->to->endOfDay()->toDateTimeString()])
            ->when($shopId, fn ($q) => $q->where('shop_id', $shopId))
            ->selectRaw("{$keyExpr} as bucket, SUM(total) as sales, SUM(profit) as profit")
            ->groupBy('bucket')
            ->toBase()
            ->get()
            ->keyBy('bucket');

        $points = collect();
        $cursor = $monthly ? $from->startOfMonth() : $from;

        while ($cursor->lessThanOrEqualTo($range->to)) {
            $key = $cursor->format($monthly ? 'Y-m' : 'Y-m-d');
            $row = $data->get($key);
            $points->push([
                'key' => $key,
                'label' => $monthly ? $cursor->format('Y/m') : $cursor->format('m/d'),
                'sales' => round((float) ($row->sales ?? 0), 2),
                'profit' => round((float) ($row->profit ?? 0), 2),
            ]);
            $cursor = $monthly ? $cursor->addMonth() : $cursor->addDay();
        }

        return ['unit' => $monthly ? 'month' : 'day', 'points' => $points];
    }

    /**
     * ملخص البائع لنفسه: عدد فواتيره ومبيعاته وربحها وعمولته.
     *
     * @return array{invoices_count: int, sales: float, profit: float, commission: float}
     */
    public function sellerSummary(User $user, DateRange $range): array
    {
        $row = Invoice::query()
            ->counted()
            ->where('user_id', $user->id)
            ->whereBetween('invoice_date', $range->bounds())
            ->selectRaw('COUNT(*) as invoices_count, COALESCE(SUM(total), 0) as sales, COALESCE(SUM(profit), 0) as profit, COALESCE(SUM(commission), 0) as commission')
            ->toBase()
            ->first();

        return [
            'invoices_count' => (int) $row->invoices_count,
            'sales' => round((float) $row->sales, 2),
            'profit' => round((float) $row->profit, 2),
            'commission' => round((float) $row->commission, 2),
        ];
    }

    /** @param  array<int, string>  $bounds */
    private function salariesTotal(array $bounds): float
    {
        app(SalaryService::class)->accrueAll();

        // الراتب يُحسب على الفترة التي تنتهي فيها مدته
        // رواتب الليرة لا سعر صرف لها قبل دفعها، فتُحسب عند سحبها بسعر يوم السحب
        return (float) SalaryEntry::query()->where('currency', 'USD')->whereBetween('period_end', $bounds)->sum('amount')
            + (float) SalaryPayout::query()->where('currency', 'SYP')->whereBetween('paid_on', $bounds)->sum('amount');
    }

    /**
     * @return array{invoices_count: int, sales: float, cost: float, gross_profit: float, commissions: float, salaries: float, discounts: float, expenses: float, net_profit: float, withdrawals: float, balance: float}
     */
    private function compose(int $count, float $sales, float $cost, float $grossProfit, float $commissions, float $expenses, float $withdrawals, float $discounts = 0, float $salaries = 0): array
    {
        $net = round($grossProfit - $commissions - $salaries - $expenses, 2);

        return [
            'invoices_count' => $count,
            'sales' => round($sales, 2),
            'cost' => round($cost, 2),
            'gross_profit' => round($grossProfit, 2),
            'commissions' => round($commissions, 2),
            'salaries' => round($salaries, 2),
            'discounts' => round($discounts, 2),
            'expenses' => round($expenses, 2),
            'net_profit' => $net,
            'withdrawals' => round($withdrawals, 2),
            'balance' => round($net - $withdrawals, 2),
        ];
    }
}
