<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Shop;
use App\Models\User;
use App\Services\InstallmentService;
use App\Services\SalaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** البيع بالتقسيط: جدول الأقساط، التحصيل، وإتاحة العمولة بقدر المحصّل. */
class InstallmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $seller;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-01-31 10:00');
        $this->admin = User::factory()->admin()->create();
        $this->seller = User::factory()->create();
        $this->seller->forceFill(['commission_rate' => 10])->save();
        $this->shop = Shop::factory()->create();
        $this->seller->shops()->attach($this->shop);
    }

    /** @param  array<string, mixed>  $overrides */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'shop_id' => $this->shop->id,
            'customer_name' => 'أم أحمد',
            'customer_phone' => '0999999999',
            'payment_type' => 'installment',
            'down_payment' => '١٠',
            'installments_count' => '3',
            'installment_frequency' => 'monthly',
            'first_due_date' => '2026-01-31',
            'items' => [['product_name' => 'غطاء', 'quantity' => 1, 'unit_price' => '110', 'unit_cost' => '60']],
        ], $overrides);
    }

    private function sell(array $overrides = []): Invoice
    {
        $this->actingAs($this->seller)->post(route('invoices.store'), $this->payload($overrides))->assertSessionHasNoErrors();

        return Invoice::query()->latest('id')->firstOrFail();
    }

    public function test_schedule_splits_the_rest_after_the_down_payment(): void
    {
        $invoice = $this->sell();
        $rows = app(InstallmentService::class)->allocation($invoice);

        $this->assertSame([3333, 3333, 3334], array_column($rows, 'cents'));
        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], array_column($rows, 'due_date'));
        $this->assertSame('10.00', $invoice->paid);
    }

    public function test_customer_is_optional_on_installment_sales(): void
    {
        $invoice = $this->sell(['customer_name' => '', 'customer_phone' => '']);

        $this->assertNull($invoice->customer_name);
        $this->assertTrue($invoice->isInstallment());
    }

    public function test_installment_sale_needs_sensible_plan(): void
    {
        $this->actingAs($this->seller)->post(route('invoices.store'), $this->payload(['down_payment' => '110']))
            ->assertSessionHasErrors('down_payment');
        $this->actingAs($this->seller)->post(route('invoices.store'), $this->payload(['first_due_date' => '2026-01-30']))
            ->assertSessionHasErrors('first_due_date');
        $this->assertSame(0, Invoice::count());
    }

    public function test_payments_fill_oldest_installment_and_never_exceed_the_rest(): void
    {
        $invoice = $this->sell();

        $this->actingAs($this->seller)->post(route('invoices.payments.store', $invoice), ['amount' => '100.01'])
            ->assertSessionHasErrors('amount');
        $this->actingAs($this->seller)->post(route('invoices.payments.store', $invoice), ['amount' => '40'])
            ->assertSessionHasNoErrors();

        $rows = app(InstallmentService::class)->allocation($invoice->refresh());
        $this->assertSame([3333, 667, 0], array_column($rows, 'paid_cents'));
        $this->assertSame('2026-02-28', $invoice->next_due_date->toDateString());
        $this->assertSame('50.00', $invoice->paid);

        $this->actingAs($this->seller)->post(route('invoices.payments.store', $invoice), ['amount' => '60']);
        $this->assertNull($invoice->refresh()->next_due_date);
    }

    public function test_commission_is_released_as_money_is_collected(): void
    {
        $invoice = $this->sell(); // ربح 50 → عمولة 5
        $salaries = app(SalaryService::class);

        $this->assertEquals(0.45, $salaries->balance($this->seller)['balance']); // 10/110
        $this->assertEquals(4.55, $salaries->balance($this->seller)['pending_commissions']);

        $this->actingAs($this->seller)->post(route('invoices.payments.store', $invoice), ['amount' => '100']);
        $this->assertEquals(5.0, $salaries->balance($this->seller)['balance']);
    }

    public function test_overdue_receivables_and_access(): void
    {
        $invoice = $this->sell();
        $this->travelTo('2026-03-01 09:00');

        $this->assertSame(
            ['outstanding' => 100, 'overdue' => 66.66, 'overdue_count' => 1],
            array_map(fn ($v) => $v == (int) $v ? (int) $v : $v, app(InstallmentService::class)->receivables()),
        );

        $this->actingAs($this->seller)->get(route('installments.index', ['status' => 'overdue']))
            ->assertInertia(fn (Assert $page) => $page->component('installments/Index')->has('invoices.data', 1));

        $other = User::factory()->create();
        $this->actingAs($other)->get(route('installments.index'))
            ->assertInertia(fn (Assert $page) => $page->has('invoices.data', 0));
        $this->actingAs($other)->post(route('invoices.payments.store', $invoice), ['amount' => '1'])->assertForbidden();
        $this->actingAs($this->seller)->delete(route('invoice-payments.destroy', InvoicePayment::sole()))->assertForbidden();
    }

    public function test_editing_keeps_collected_money_consistent(): void
    {
        $invoice = $this->sell();
        $this->actingAs($this->seller)->post(route('invoices.payments.store', $invoice), ['amount' => '40']);
        $edit = fn (array $overrides) => $this->actingAs($this->admin)->put(route('invoices.update', $invoice), $this->payload([
            'user_id' => $this->seller->id, 'invoice_date' => '2026-01-31', ...$overrides,
        ]));

        $edit(['payment_type' => 'cash'])->assertSessionHasErrors('payment_type');
        $edit(['items' => [['product_name' => 'غطاء', 'quantity' => 1, 'unit_price' => '45', 'unit_cost' => '20']]])
            ->assertSessionHasErrors('down_payment');

        $edit(['installments_count' => '2'])->assertSessionHasNoErrors();
        $this->assertSame([4000, 0], array_column(app(InstallmentService::class)->allocation($invoice->refresh()), 'paid_cents'));
    }

    public function test_offline_installment_sale_syncs_and_print_has_no_cost(): void
    {
        $response = $this->actingAs($this->seller)->postJson(route('offline.invoices.store'), $this->payload([
            'client_uuid' => '0d9c5b7e-1111-4222-8333-944455556666',
            'offline_created_at' => now()->toIso8601String(),
        ]))->assertCreated();

        $this->actingAs($this->seller)->get(route('invoices.print', $response->json('invoice.id')))
            ->assertInertia(fn (Assert $page) => $page
                ->component('invoices/Print')
                ->has('invoice.plan.installments', 3)
                ->missing('invoice.profit'));
    }

    public function test_invoices_page_can_show_installment_invoices_only(): void
    {
        $this->sell();
        $this->sell(['payment_type' => 'cash']);

        $this->actingAs($this->seller)->get(route('invoices.index', ['payment' => 'installment']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('invoices.data', 1)
                ->where('installmentCount', 1)
                ->where('totals.paid', 10)
                ->where('totals.remaining', 100));
    }
}
