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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BackendHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function sellerWithShop(): array
    {
        $shop = Shop::factory()->create();
        $seller = User::factory()->create();
        $seller->shops()->attach($shop);

        return [$seller, $shop];
    }

    public function test_invoice_number_collision_is_retried_instead_of_failing(): void
    {
        [$seller, $shop] = $this->sellerWithShop();
        $calls = 0;

        // محاكاة بائع آخر حفظ نفس الرقم التسلسلي في نفس اللحظة (مرة واحدة فقط)
        Invoice::creating(function (Invoice $invoice) use (&$calls) {
            if (++$calls === 1) {
                DB::table('invoices')->insert($invoice->getAttributes() + ['created_at' => now(), 'updated_at' => now()]);
            }
        });

        $invoice = app(InvoiceService::class)->create([
            'shop_id' => $shop->id,
            'user_id' => $seller->id,
            'invoice_date' => today()->toDateString(),
            'items' => [['product_name' => 'x', 'quantity' => 1, 'unit_price' => 10, 'unit_cost' => 4]],
        ], $seller);

        $this->assertSame(2, $calls);
        $this->assertSame(now()->year.'-0001', $invoice->number);
        $this->assertSame(1, Invoice::count());
        $this->assertCount(1, $invoice->items);
    }

    public function test_totals_beyond_the_column_limit_get_a_validation_error_not_a_500(): void
    {
        [$seller, $shop] = $this->sellerWithShop();

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [['product_name' => 'x', 'quantity' => '1000000', 'unit_price' => '99999999', 'unit_cost' => '0']],
        ])->assertSessionHasErrors('items');

        $this->assertSame(0, Invoice::count());
    }

    public function test_decimal_validation_message_is_readable_arabic(): void
    {
        [$seller, $shop] = $this->sellerWithShop();

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [['product_name' => 'x', 'quantity' => '1', 'unit_price' => '1.234', 'unit_cost' => '0']],
        ])->assertSessionHasErrors('items.0.unit_price');

        // كانت الرسالة تظهر "لا يتجاوز 0,2 خانة عشرية"
        $message = __('validation.decimal', ['attribute' => 'السعر', 'decimal' => '0,2']);
        $this->assertStringContainsString('بخانتين عشريتين', $message);
        $this->assertStringNotContainsString('0,2', $message);
    }

    public function test_nested_arrays_in_item_fields_are_rejected_without_crashing(): void
    {
        [$seller, $shop] = $this->sellerWithShop();

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [['product_name' => ['x'], 'quantity' => '1', 'unit_price' => '1', 'unit_cost' => '0']],
        ])->assertSessionHasErrors('items.0.product_name');
    }

    public function test_month_period_includes_expenses_dated_later_in_the_same_month(): void
    {
        $shop = Shop::factory()->create();
        $category = ExpenseCategory::create(['name' => 'إيجار']);
        $endOfMonth = today()->endOfMonth()->toDateString();

        // إيجار الشهر يُسجَّل غالباً بتاريخ آخر الشهر قبل وصوله
        Expense::create(['shop_id' => $shop->id, 'expense_category_id' => $category->id, 'amount' => 200, 'expense_date' => $endOfMonth]);

        $summary = app(FinanceReport::class)->summary(DateRange::forPeriod('month'), $shop->id);

        $this->assertEquals(200.0, $summary['expenses']);
        $this->assertEquals(-200.0, $summary['net_profit']);
    }

    public function test_periods_cover_the_whole_week_month_and_year(): void
    {
        $week = DateRange::forPeriod('week');
        $this->assertTrue($week->from->isSaturday());
        $this->assertTrue($week->to->isFriday());
        $this->assertSame(6, (int) $week->from->diffInDays($week->to));

        $month = DateRange::forPeriod('month');
        $this->assertSame(today()->startOfMonth()->toDateString(), $month->from->toDateString());
        $this->assertSame(today()->endOfMonth()->toDateString(), $month->to->toDateString());

        $year = DateRange::forPeriod('year');
        $this->assertSame(today()->year.'-12-31', $year->to->toDateString());
    }

    public function test_invalid_custom_dates_fall_back_instead_of_overflowing(): void
    {
        $range = DateRange::forPeriod('custom', '2026-02-31', 'not-a-date');

        $this->assertSame(today()->startOfMonth()->toDateString(), $range->from->toDateString());
        $this->assertSame(today()->endOfMonth()->toDateString(), $range->to->toDateString());

        $valid = DateRange::forPeriod('custom', '2026-03-10', '2026-03-01');
        $this->assertSame(['2026-03-01', '2026-03-10'], [$valid->from->toDateString(), $valid->to->toDateString()]);
    }

    public function test_array_query_parameters_do_not_crash_list_pages(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/invoices?q[]=x&period[]=month')->assertOk();
        $this->actingAs($admin)->get('/expenses?shop_id[]=1&period[]=x')->assertOk();
        $this->actingAs($admin)->get('/withdrawals?q[]=x')->assertOk();
        $this->actingAs($admin)->get('/reports?period=custom&from[]=x&to[]=y')->assertOk();
        $this->actingAs($admin)->get('/dashboard?period[]=year')->assertOk();
    }

    public function test_usernames_are_stored_lowercase_and_unique_regardless_of_case(): void
    {
        $admin = User::factory()->admin()->create();
        $payload = ['name' => 'سامر', 'role' => User::ROLE_SELLER, 'password' => 'secret123', 'is_active' => '1'];

        $this->actingAs($admin)
            ->post(route('users.store'), $payload + ['username' => ' Samer.K '])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['username' => 'samer.k']);

        $this->actingAs($admin)
            ->post(route('users.store'), $payload + ['username' => 'SAMER.K'])
            ->assertSessionHasErrors('username');
        $this->assertSame(1, User::where('role', User::ROLE_SELLER)->count());
    }

    public function test_login_ignores_username_case(): void
    {
        $user = User::factory()->create(['username' => 'samer', 'password' => 'secret123']);

        $this->post('/login', ['username' => 'Samer ', 'password' => 'secret123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }
}
