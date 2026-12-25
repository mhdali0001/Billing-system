<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** الفواتير المحفوظة على جهاز البائع بدون إنترنت وإرسالها عند عودة الاتصال (POST /offline/invoices). */
class OfflineInvoiceSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sellerWithShop(): array
    {
        $shop = Shop::factory()->create();
        $seller = User::factory()->create();
        $seller->shops()->attach($shop);

        return [$seller, $shop];
    }

    private function payload(Shop $shop, array $overrides = []): array
    {
        return array_merge([
            'client_uuid' => (string) Str::uuid(),
            'offline_created_at' => now()->subHours(3)->toIso8601String(),
            'shop_id' => $shop->id,
            'customer_name' => 'أم سامر',
            'discount' => '٢',
            'items' => [
                ['product_name' => 'مفرش سفرة', 'quantity' => '2', 'unit_price' => '30', 'unit_cost' => '18'],
            ],
        ], $overrides);
    }

    public function test_seller_syncs_an_offline_invoice_dated_when_it_was_entered(): void
    {
        Carbon::setTestNow('2026-12-23 10:00:00');
        [$seller, $shop] = $this->sellerWithShop();
        $payload = $this->payload($shop, [
            // دخلت قبل يومين على الجهاز (بتوقيت UTC من المتصفح) → 2026-12-21 13:15 بتوقيت دمشق
            'offline_created_at' => '2026-12-21T10:15:00.000Z',
            // قيم مزيفة يجب تجاهلها: الخادم يحسب بنفسه، والبائع لا يختار البائع
            'total' => '1',
            'user_id' => 999,
        ]);

        $response = $this->actingAs($seller)->postJson(route('offline.invoices.store'), $payload);

        $invoice = Invoice::sole();
        $response->assertCreated()->assertExactJson([
            'status' => 'created',
            'invoice' => ['id' => $invoice->id, 'number' => '2026-0001', 'url' => route('invoices.show', $invoice)],
        ]);

        $this->assertSame($payload['client_uuid'], $invoice->client_uuid);
        $this->assertSame($seller->id, $invoice->user_id);
        $this->assertSame($seller->id, $invoice->created_by);
        $this->assertSame('2026-12-21', $invoice->invoice_date->toDateString());
        $this->assertSame('2026-12-21 13:15', $invoice->offline_created_at->format('Y-m-d H:i'));
        $this->assertSame('60.00', $invoice->subtotal);
        $this->assertSame('2.00', $invoice->discount);
        $this->assertSame('58.00', $invoice->total);
        $this->assertSame('22.00', $invoice->profit);
        $this->assertTrue($invoice->wasEnteredOffline());
    }

    public function test_the_same_invoice_sent_twice_is_saved_once(): void
    {
        [$seller, $shop] = $this->sellerWithShop();
        $payload = $this->payload($shop);

        $first = $this->actingAs($seller)->postJson(route('offline.invoices.store'), $payload)->assertCreated();
        $second = $this->actingAs($seller)->postJson(route('offline.invoices.store'), $payload)->assertOk();

        $this->assertSame(1, Invoice::count());
        $this->assertSame('duplicate', $second->json('status'));
        $this->assertSame($first->json('invoice'), $second->json('invoice'));
    }

    public function test_a_duplicate_is_returned_even_if_the_data_would_now_be_rejected(): void
    {
        [$seller, $shop] = $this->sellerWithShop();
        $payload = $this->payload($shop);
        $this->actingAs($seller)->postJson(route('offline.invoices.store'), $payload)->assertCreated();

        // عُطّل المحل بعد حفظ الفاتورة، ثم وصلت نسختها الثانية: تبقى «محفوظة» لا «مرفوضة»
        $shop->update(['is_active' => false]);

        $this->actingAs($seller)->postJson(route('offline.invoices.store'), $payload)
            ->assertOk()
            ->assertJsonPath('status', 'duplicate');
        $this->assertSame(1, Invoice::count());
    }

    public function test_device_time_in_the_future_or_too_old_falls_back_to_now(): void
    {
        Carbon::setTestNow('2026-12-23 10:00:00');
        [$seller, $shop] = $this->sellerWithShop();

        $this->actingAs($seller)->postJson(route('offline.invoices.store'), $this->payload($shop, [
            'offline_created_at' => '2027-03-01T08:00:00Z',
        ]))->assertCreated();
        $this->actingAs($seller)->postJson(route('offline.invoices.store'), $this->payload($shop, [
            'offline_created_at' => '2020-01-01T08:00:00Z',
        ]))->assertCreated();
        $this->actingAs($seller)->postJson(route('offline.invoices.store'), $this->payload($shop, [
            'offline_created_at' => 'ليس تاريخاً',
        ]))->assertCreated();

        foreach (Invoice::all() as $invoice) {
            $this->assertSame('2026-12-23', $invoice->invoice_date->toDateString());
            $this->assertSame('2026-12-23 10:00', $invoice->offline_created_at->format('Y-m-d H:i'));
        }
    }

    public function test_invoice_entered_on_new_years_eve_keeps_its_year(): void
    {
        Carbon::setTestNow('2027-01-01 09:00:00');
        [$seller, $shop] = $this->sellerWithShop();

        $this->actingAs($seller)->postJson(route('offline.invoices.store'), $this->payload($shop, [
            'offline_created_at' => '2026-12-31T19:30:00Z', // 22:30 بتوقيت دمشق
        ]))->assertCreated()->assertJsonPath('invoice.number', '2026-0001');

        $this->assertSame('2026-12-31', Invoice::sole()->invoice_date->toDateString());
    }

    public function test_invalid_offline_invoice_returns_json_errors(): void
    {
        [$seller] = $this->sellerWithShop();
        $otherShop = Shop::factory()->create();

        $this->actingAs($seller)->postJson(route('offline.invoices.store'), $this->payload($otherShop, [
            'items' => [['product_name' => '', 'quantity' => '0', 'unit_price' => '5', 'unit_cost' => '1']],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['shop_id', 'items.0.product_name', 'items.0.quantity']);

        $this->assertSame(0, Invoice::count());
    }

    public function test_client_uuid_is_required_when_syncing(): void
    {
        [$seller, $shop] = $this->sellerWithShop();

        $this->actingAs($seller)->postJson(route('offline.invoices.store'), $this->payload($shop, ['client_uuid' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_uuid');
        $this->actingAs($seller)->postJson(route('offline.invoices.store'), $this->payload($shop, ['client_uuid' => 'abc']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_uuid');
    }

    public function test_guest_gets_401_so_the_browser_keeps_the_invoice(): void
    {
        $shop = Shop::factory()->create();

        $this->postJson(route('offline.invoices.store'), $this->payload($shop))->assertUnauthorized();
        $this->getJson(route('offline.ping'))->assertUnauthorized();
        $this->assertSame(0, Invoice::count());
    }

    public function test_expired_csrf_token_returns_419_json_but_redirects_pages_back(): void
    {
        // اختبارات Laravel تتجاوز فحص CSRF، فنرمي نفس الاستثناء من مسار تجريبي
        Route::middleware('web')->post('/_test/token-mismatch', fn () => throw new TokenMismatchException);

        // المزامنة (JSON) تأخذ 419 فتجدّد الرمز وتعيد المحاولة
        $this->postJson('/_test/token-mismatch')->assertStatus(419);
        // الصفحات العادية ترجع للخلف مع رسالة كما كانت
        $this->from('/invoices/create')->post('/_test/token-mismatch')
            ->assertStatus(303)
            ->assertRedirect('/invoices/create');
    }

    public function test_a_uuid_used_by_another_user_is_rejected_without_revealing_the_invoice(): void
    {
        [$seller, $shop] = $this->sellerWithShop();
        [$other, $otherShop] = $this->sellerWithShop();
        $payload = $this->payload($shop);
        $this->actingAs($seller)->postJson(route('offline.invoices.store'), $payload)->assertCreated();

        $this->actingAs($other)->postJson(route('offline.invoices.store'), $this->payload($otherShop, ['client_uuid' => $payload['client_uuid']]))
            ->assertStatus(409)
            ->assertJsonMissingPath('invoice');
        $this->assertSame(1, Invoice::count());
    }

    public function test_admin_offline_invoice_keeps_the_chosen_seller_and_date(): void
    {
        Carbon::setTestNow('2026-12-23 10:00:00');
        $admin = User::factory()->admin()->create();
        [$seller, $shop] = $this->sellerWithShop();

        $this->actingAs($admin)->postJson(route('offline.invoices.store'), $this->payload($shop, [
            'user_id' => $seller->id,
            'invoice_date' => '2026-12-20',
        ]))->assertCreated();

        $invoice = Invoice::sole();
        $this->assertSame($seller->id, $invoice->user_id);
        $this->assertSame($admin->id, $invoice->created_by);
        $this->assertSame('2026-12-20', $invoice->invoice_date->toDateString());
    }

    public function test_online_store_with_the_same_client_uuid_does_not_duplicate(): void
    {
        [$seller, $shop] = $this->sellerWithShop();
        $payload = $this->payload($shop);
        unset($payload['offline_created_at']);

        $this->actingAs($seller)->post(route('invoices.store'), $payload);
        $invoice = Invoice::sole();
        $this->assertFalse($invoice->wasEnteredOffline());

        $this->actingAs($seller)->post(route('invoices.store'), $payload)
            ->assertRedirect(route('invoices.show', $invoice))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'محفوظة من قبل'));
        $this->assertSame(1, Invoice::count());

        // ثم وصلت نفس الفاتورة من طابور الجهاز (انتهت مهلة الطلب الأول فحُفظت محلياً): لا تتكرر
        $this->actingAs($seller)->postJson(route('offline.invoices.store'), $payload)
            ->assertOk()
            ->assertJsonPath('invoice.number', $invoice->number);
        $this->assertSame(1, Invoice::count());
    }

    public function test_invoice_page_shows_when_it_was_entered_offline(): void
    {
        Carbon::setTestNow('2026-12-23 10:00:00');
        [$seller, $shop] = $this->sellerWithShop();
        $this->actingAs($seller)->postJson(route('offline.invoices.store'), $this->payload($shop, [
            'offline_created_at' => '2026-12-23T05:30:00Z',
        ]))->assertCreated();

        $this->actingAs($seller)->get(route('invoices.show', Invoice::sole()))
            ->assertInertia(fn (Assert $page) => $page
                ->component('invoices/Show')
                ->where('invoice.offline_created_at', '2026-12-23 08:30')
                ->where('invoice.created_at', '2026-12-23 10:00'));
    }

    public function test_create_page_sends_shop_address_and_phone_for_offline_printing(): void
    {
        $shop = Shop::factory()->create(['address' => 'الحميدية', 'phone' => '011 222 3333']);
        $seller = User::factory()->create();
        $seller->shops()->attach($shop);

        $this->actingAs($seller)->get(route('invoices.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('invoices/Create')
                ->where('shops.0.address', 'الحميدية')
                ->where('shops.0.phone', '011 222 3333'));
    }

    public function test_ping_answers_204_for_signed_in_users(): void
    {
        [$seller] = $this->sellerWithShop();

        $this->actingAs($seller)->getJson(route('offline.ping'))->assertNoContent();
    }
}
