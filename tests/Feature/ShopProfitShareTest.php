<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\SalaryEntry;
use App\Models\Shop;
use App\Models\User;
use App\Services\FinanceReport;
use App\Services\InvoiceService;
use App\Support\DateRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ShopProfitShareTest extends TestCase
{
    use RefreshDatabase;

    public function test_shop_profit_includes_its_share_of_salaries_and_general_expenses(): void
    {
        $admin = User::factory()->admin()->create();
        $seller = User::factory()->create();
        [$a, $b, $c] = Shop::factory()->count(3)->create()->all();
        $seller->shops()->attach([$a->id, $b->id]);

        // مبيعاته: 30 في الأول و 10 في الثاني، فيتحمل الأول ثلاثة أرباع راتبه
        foreach ([[$a, '30'], [$b, '10']] as [$shop, $price]) {
            app(InvoiceService::class)->create([
                'shop_id' => $shop->id, 'user_id' => $seller->id, 'invoice_date' => today()->toDateString(),
                'items' => [['product_name' => 'غطاء', 'quantity' => 1, 'unit_price' => $price, 'unit_cost' => '0']],
            ], $seller);
        }
        SalaryEntry::create(['user_id' => $seller->id, 'type' => 'weekly', 'currency' => 'USD', 'period_start' => today()->subDays(6), 'period_end' => today(), 'amount' => 100]);
        Expense::create(['shop_id' => null, 'expense_category_id' => ExpenseCategory::create(['name' => 'عام'])->id, 'amount' => 10, 'expense_date' => today(), 'created_by' => $admin->id]);

        $report = app(FinanceReport::class);
        $range = DateRange::forPeriod('month');
        [$first, $second, $third] = array_map(fn (Shop $shop) => $report->summary($range, $shop->id), [$a, $b, $c]);

        $this->assertEquals([75.0, 25.0, 0.0], [$first['salaries'], $second['salaries'], $third['salaries']]);
        $this->assertEquals([3.34, 3.33, 3.33], [$first['general_expenses'], $second['general_expenses'], $third['general_expenses']]);
        $this->assertEquals(-48.34, $first['net_profit']);
        // مجموع المحلات = الصافي العام
        $this->assertEquals($report->summary($range)['net_profit'], round($first['net_profit'] + $second['net_profit'] + $third['net_profit'], 2));
        $this->assertEquals(0.0, $report->byShop($range)['general_expenses']);

        $this->actingAs($admin)->get(route('shops.show', $a))->assertInertia(fn (Assert $page) => $page
            ->component('shops/Show')
            ->where('summary.net_profit', -48.34));
    }
}
