<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Shop;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\FinanceReport;
use App\Services\InvoiceService;
use App\Support\DateRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_shop_profit_is_sales_minus_cost_minus_expenses_then_withdrawals(): void
    {
        $service = app(InvoiceService::class);
        $report = app(FinanceReport::class);
        $admin = User::factory()->admin()->create();
        $seller = User::factory()->create();
        $a = Shop::factory()->create(['name' => 'أ']);
        $b = Shop::factory()->create(['name' => 'ب']);
        $category = ExpenseCategory::create(['name' => 'إيجار']);
        $today = today()->toDateString();

        $item = fn ($price, $cost, $qty = 1) => ['product_name' => 'x', 'quantity' => $qty, 'unit_price' => $price, 'unit_cost' => $cost];

        // المحل أ: مبيعات 300، تكلفة 120
        $service->create(['shop_id' => $a->id, 'user_id' => $seller->id, 'invoice_date' => $today, 'items' => [$item(100, 40, 2)]], $seller);
        $service->create(['shop_id' => $a->id, 'user_id' => $seller->id, 'invoice_date' => $today, 'items' => [$item(100, 40)]], $seller);
        // فاتورة ملغاة لا تدخل في الحساب
        $cancelled = $service->create(['shop_id' => $a->id, 'user_id' => $seller->id, 'invoice_date' => $today, 'items' => [$item(1000, 1)]], $seller);
        $service->cancel($cancelled, $admin);
        // المحل ب: مبيعات 50، تكلفة 30
        $service->create(['shop_id' => $b->id, 'user_id' => $seller->id, 'invoice_date' => $today, 'items' => [$item(50, 30)]], $seller);
        // فاتورة خارج الفترة
        $service->create(['shop_id' => $a->id, 'user_id' => $seller->id, 'invoice_date' => today()->subYears(2)->toDateString(), 'items' => [$item(999, 1)]], $seller);

        Expense::create(['shop_id' => $a->id, 'expense_category_id' => $category->id, 'amount' => 70, 'expense_date' => $today]);
        Expense::create(['shop_id' => null, 'expense_category_id' => $category->id, 'amount' => 10, 'expense_date' => $today]); // عام
        Withdrawal::create(['shop_id' => $a->id, 'amount' => 25, 'withdrawal_date' => $today, 'recipient' => 'المالك']);

        $range = DateRange::forPeriod('month');

        $shopA = $report->summary($range, $a->id);
        $this->assertSame(2, $shopA['invoices_count']);
        $this->assertEquals(300.0, $shopA['sales']);
        $this->assertEquals(120.0, $shopA['cost']);
        $this->assertEquals(180.0, $shopA['gross_profit']);
        $this->assertEquals(75.0, $shopA['expenses']);
        $this->assertEquals(105.0, $shopA['net_profit']);
        $this->assertEquals(0.0, $shopA['withdrawals']);
        $this->assertEquals(105.0, $shopA['balance']); // سحب المالك لا يُنسب لمحل

        // الإجمالي يشمل المصاريف العامة
        $all = $report->summary($range);
        $this->assertEquals(350.0, $all['sales']);
        $this->assertEquals(200.0, $all['gross_profit']);
        $this->assertEquals(80.0, $all['expenses']);
        $this->assertEquals(120.0, $all['net_profit']);

        $byShop = $report->byShop($range);
        $this->assertEquals(0.0, $byShop['general_expenses']);
        $rowB = $byShop['rows']->firstWhere('shop.id', $b->id);
        $this->assertEquals(15.0, $rowB['net_profit']);

        $timeline = $report->timeline($range);
        $this->assertEquals(350.0, $timeline['points']->sum('sales'));

        $top = $report->topProducts($range);
        $this->assertEquals(350.0, (float) $top->first()->sales);

        $sellers = $report->bySeller($range);
        $this->assertSame(3, $sellers->first()['invoices_count']);
    }

    public function test_seller_summary_counts_only_own_active_invoices(): void
    {
        $service = app(InvoiceService::class);
        $shop = Shop::factory()->create();
        $me = User::factory()->create();
        $other = User::factory()->create();
        $item = ['product_name' => 'x', 'quantity' => 1, 'unit_price' => 30, 'unit_cost' => 10];

        $service->create(['shop_id' => $shop->id, 'user_id' => $me->id, 'invoice_date' => today()->toDateString(), 'items' => [$item]], $me);
        $service->create(['shop_id' => $shop->id, 'user_id' => $other->id, 'invoice_date' => today()->toDateString(), 'items' => [$item]], $other);

        $summary = app(FinanceReport::class)->sellerSummary($me, DateRange::forPeriod('today'));
        $this->assertSame(1, $summary['invoices_count']);
        $this->assertEquals(30.0, $summary['sales']);
        $this->assertEquals(20.0, $summary['profit']);
    }
}
