<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\Shop;
use App\Models\User;
use App\Services\FinanceReport;
use App\Services\InvoiceService;
use App\Support\DateRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** عمولة البائع: نسبة من ربح فواتيره يحددها المدير، تُحفظ في كل فاتورة وتُخصم من صافي الربح كبند مستقل. */
class SellerCommissionTest extends TestCase
{
    use RefreshDatabase;

    private function item(float $price, float $cost, float $qty = 1): array
    {
        return ['product_name' => 'مفرش', 'quantity' => $qty, 'unit_price' => $price, 'unit_cost' => $cost];
    }

    private function invoiceFor(User $seller, Shop $shop, array $items, float $discount = 0): Invoice
    {
        return app(InvoiceService::class)->create([
            'shop_id' => $shop->id,
            'user_id' => $seller->id,
            'invoice_date' => today()->toDateString(),
            'items' => $items,
            'discount' => $discount,
        ], $seller);
    }

    public function test_commission_formula_in_cents(): void
    {
        $this->assertSame('18.00', InvoiceService::commission('180.00', '10.00'));
        $this->assertSame('4.17', InvoiceService::commission('33.33', '12.50')); // 4.16625
        $this->assertSame('0.00', InvoiceService::commission('-15.00', '10.00')); // الفاتورة الخاسرة بلا عمولة
        $this->assertSame('0.00', InvoiceService::commission('50.00', '0'));
        $this->assertSame('50.00', InvoiceService::commission('50.00', '100'));
    }

    public function test_invoice_snapshots_the_seller_rate_and_new_rate_applies_to_new_invoices_only(): void
    {
        $seller = User::factory()->create(['commission_rate' => 10]);
        $shop = Shop::factory()->create();
        $seller->shops()->attach($shop);

        // ربح = (100 − 40) × 2 − خصم 20 = 100 → عمولة 10
        $first = $this->invoiceFor($seller, $shop, [$this->item(100, 40, 2)], 20);
        $this->assertSame('10.00', $first->commission_rate);
        $this->assertSame('100.00', $first->profit);
        $this->assertSame('10.00', $first->commission);

        $seller->update(['commission_rate' => 15]);

        $this->assertSame('10.00', $first->fresh()->commission, 'تغيير النسبة لا يغيّر الفواتير السابقة');

        $second = $this->invoiceFor($seller, $shop, [$this->item(100, 40)]);
        $this->assertSame('15.00', $second->commission_rate);
        $this->assertSame('9.00', $second->commission);
    }

    public function test_seller_cannot_set_own_rate_through_invoice_input(): void
    {
        $seller = User::factory()->create(['commission_rate' => 5]);
        $shop = Shop::factory()->create();
        $seller->shops()->attach($shop);

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'commission_rate' => 90,
            'commission' => 999,
            'items' => [$this->item(100, 40)],
        ])->assertRedirect();

        $invoice = Invoice::sole();
        $this->assertSame('5.00', $invoice->commission_rate);
        $this->assertSame('3.00', $invoice->commission);
    }

    public function test_admin_edit_keeps_invoice_rate_for_same_seller_and_uses_new_sellers_rate_on_reassign(): void
    {
        $admin = User::factory()->admin()->create();
        $samer = User::factory()->create(['commission_rate' => 10]);
        $layla = User::factory()->create(['commission_rate' => 20]);
        $shop = Shop::factory()->create();
        $samer->shops()->attach($shop);

        $invoice = $this->invoiceFor($samer, $shop, [$this->item(100, 40)]);
        $samer->update(['commission_rate' => 30]);

        $payload = fn (int $userId, float $price) => [
            'shop_id' => $shop->id,
            'user_id' => $userId,
            'invoice_date' => today()->toDateString(),
            'items' => [$this->item($price, 40)],
        ];

        // نفس البائع: تبقى نسبة الفاتورة 10% ويُعاد حساب العمولة على الربح الجديد (160 − 40 = 120)
        $this->actingAs($admin)->put(route('invoices.update', $invoice), $payload($samer->id, 160))->assertRedirect();
        $invoice->refresh();
        $this->assertSame('10.00', $invoice->commission_rate);
        $this->assertSame('12.00', $invoice->commission);

        // نُقلت الفاتورة لبائعة أخرى: نسبتها الحالية 20%
        $this->actingAs($admin)->put(route('invoices.update', $invoice), $payload($layla->id, 160))->assertRedirect();
        $invoice->refresh();
        $this->assertSame('20.00', $invoice->commission_rate);
        $this->assertSame('24.00', $invoice->commission);
    }

    public function test_admin_has_no_commission_on_own_invoices(): void
    {
        $admin = User::factory()->admin()->create(['commission_rate' => 50]);
        $shop = Shop::factory()->create();

        $invoice = $this->invoiceFor($admin, $shop, [$this->item(100, 40)]);

        $this->assertSame('0.00', $invoice->commission_rate);
        $this->assertSame('0.00', $invoice->commission);
    }

    public function test_commissions_are_a_separate_line_deducted_from_net_profit(): void
    {
        $admin = User::factory()->admin()->create();
        $samer = User::factory()->create(['commission_rate' => 10]);
        $layla = User::factory()->create(['commission_rate' => 25]);
        $a = Shop::factory()->create(['name' => 'أ']);
        $b = Shop::factory()->create(['name' => 'ب']);
        $category = ExpenseCategory::create(['name' => 'إيجار']);

        $this->invoiceFor($samer, $a, [$this->item(300, 100)]);   // ربح 200 → عمولة 20
        $this->invoiceFor($layla, $b, [$this->item(100, 60)]);    // ربح 40 → عمولة 10
        $cancelled = $this->invoiceFor($samer, $a, [$this->item(1000, 0)]); // ملغاة: لا عمولة
        app(InvoiceService::class)->cancel($cancelled, $admin);
        Expense::create(['shop_id' => $a->id, 'expense_category_id' => $category->id, 'amount' => 50, 'expense_date' => today()->toDateString()]);

        $report = app(FinanceReport::class);
        $range = DateRange::forPeriod('month');

        $all = $report->summary($range);
        $this->assertEquals(240.0, $all['gross_profit']);
        $this->assertEquals(30.0, $all['commissions']);
        $this->assertEquals(50.0, $all['expenses']);
        $this->assertEquals(160.0, $all['net_profit']); // 240 − 30 − 50
        $this->assertEquals(160.0, $all['balance']);

        $shopA = $report->summary($range, $a->id);
        $this->assertEquals(20.0, $shopA['commissions']);
        $this->assertEquals(130.0, $shopA['net_profit']); // 200 − 20 − 50

        $rowB = $report->byShop($range)['rows']->firstWhere('shop.id', $b->id);
        $this->assertEquals(10.0, $rowB['commissions']);
        $this->assertEquals(30.0, $rowB['net_profit']);

        $sellers = $report->bySeller($range)->keyBy(fn ($row) => $row['user']->id);
        $this->assertEquals(20.0, $sellers[$samer->id]['commission']);
        $this->assertEquals(10.0, $sellers[$layla->id]['commission']);

        $this->assertEquals(20.0, $report->sellerSummary($samer, $range)['commission']);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.commissions', 30)
                ->where('summary.net_profit', 160)
                ->where('byShop.rows.0.commissions', 20));

        $this->actingAs($admin)->get(route('reports'))
            ->assertInertia(fn (Assert $page) => $page->where('sellers.0.commission', 20));
    }

    public function test_seller_sees_own_rate_and_commission(): void
    {
        $seller = User::factory()->create(['commission_rate' => 12.5]);
        $shop = Shop::factory()->create();
        $seller->shops()->attach($shop);
        $invoice = $this->invoiceFor($seller, $shop, [$this->item(100, 20)]); // ربح 80 → عمولة 10

        $this->actingAs($seller)->get(route('seller.summary'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('seller/Summary')
                ->where('commissionRate', 12.5)
                ->where('today.commission', 10)
                ->where('month.commission', 10));

        $this->actingAs($seller)->get(route('invoices.show', $invoice))
            ->assertInertia(fn (Assert $page) => $page
                ->where('invoice.commission_rate', 12.5)
                ->where('invoice.commission', '10.00'));

        // نسخة الزبون المطبوعة لا تحمل العمولة
        $this->actingAs($seller)->get(route('invoices.print', $invoice))
            ->assertInertia(fn (Assert $page) => $page
                ->missing('invoice.commission')
                ->missing('invoice.commission_rate'));
    }

    public function test_admin_sets_seller_rate_from_user_form(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'سامر',
            'username' => 'samer',
            'password' => 'secret123',
            'role' => 'seller',
            'commission_rate' => '١٢٫٥٪',
            'is_active' => true,
        ])->assertRedirect(route('users.index'));

        $samer = User::where('username', 'samer')->sole();
        $this->assertSame('12.50', $samer->commission_rate);

        $this->actingAs($admin)->get(route('users.edit', $samer))
            ->assertInertia(fn (Assert $page) => $page->where('user.commission_rate', '12.5'));
        $this->actingAs($admin)->get(route('users.index'))
            ->assertInertia(fn (Assert $page) => $page->where('users.1.commission_rate', 12.5));

        $base = ['name' => 'سامر', 'username' => 'samer', 'role' => 'seller', 'is_active' => true];

        $this->actingAs($admin)->put(route('users.update', $samer), $base + ['commission_rate' => '101'])
            ->assertSessionHasErrors('commission_rate');
        $this->actingAs($admin)->put(route('users.update', $samer), $base + ['commission_rate' => '-1'])
            ->assertSessionHasErrors('commission_rate');
        $this->actingAs($admin)->put(route('users.update', $samer), $base + ['commission_rate' => '10.555'])
            ->assertSessionHasErrors('commission_rate');

        // حقل فارغ = بلا عمولة
        $this->actingAs($admin)->put(route('users.update', $samer), $base + ['commission_rate' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('0.00', $samer->fresh()->commission_rate);

        // المدير لا عمولة له حتى لو أُرسلت نسبة
        $this->actingAs($admin)->put(route('users.update', $samer), ['role' => 'admin', 'commission_rate' => '10'] + $base)
            ->assertSessionHasNoErrors();
        $this->assertSame('0.00', $samer->fresh()->commission_rate);
    }
}
