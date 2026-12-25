<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function sellerWithShop(): array
    {
        $shop = Shop::factory()->create();
        $seller = User::factory()->create();
        $seller->shops()->attach($shop);

        return [$seller, $shop];
    }

    public function test_seller_creates_invoice_and_server_computes_totals(): void
    {
        [$seller, $shop] = $this->sellerWithShop();

        $response = $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'customer_name' => 'أبو محمد',
            'discount' => '5',
            // قيم مزيفة يجب تجاهلها: الخادم يحسب بنفسه
            'total' => '1',
            'items' => [
                ['product_name' => '  مفرش   سفرة  ', 'quantity' => '2', 'unit_price' => '42.50', 'unit_cost' => '24'],
                ['product_name' => 'جلالة طاولة', 'quantity' => '1.5', 'unit_price' => '10', 'unit_cost' => '4.25'],
                ['product_name' => '', 'quantity' => '', 'unit_price' => '', 'unit_cost' => ''], // سطر فارغ يُتجاهل
            ],
        ]);

        $invoice = Invoice::with('items')->sole();
        $response->assertRedirect(route('invoices.show', $invoice));

        $this->assertSame(now()->year.'-0001', $invoice->number);
        $this->assertSame($seller->id, $invoice->user_id);
        $this->assertSame(today()->toDateString(), $invoice->invoice_date->toDateString());
        $this->assertCount(2, $invoice->items);
        $this->assertSame('مفرش سفرة', $invoice->items[0]->product_name);
        // 2×42.50 + 1.5×10 = 100.00 ; التكلفة 2×24 + 1.5×4.25 = 54.375 → 54.38
        $this->assertSame('100.00', $invoice->subtotal);
        $this->assertSame('5.00', $invoice->discount);
        $this->assertSame('95.00', $invoice->total);
        $this->assertSame('54.38', $invoice->total_cost);
        $this->assertSame('40.62', $invoice->profit);
    }

    public function test_invoice_numbers_are_sequential(): void
    {
        [$seller, $shop] = $this->sellerWithShop();
        $payload = ['shop_id' => $shop->id, 'items' => [['product_name' => 'x', 'quantity' => 1, 'unit_price' => 1, 'unit_cost' => 0]]];

        $this->actingAs($seller)->post(route('invoices.store'), $payload);
        $this->actingAs($seller)->post(route('invoices.store'), $payload);

        $this->assertSame([now()->year.'-0001', now()->year.'-0002'], Invoice::orderBy('id')->pluck('number')->all());
    }

    public function test_arabic_indic_digits_are_accepted(): void
    {
        [$seller, $shop] = $this->sellerWithShop();

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [['product_name' => 'مخدة', 'quantity' => '٣', 'unit_price' => '١٢٫٥', 'unit_cost' => '٥']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('37.50', Invoice::sole()->total);
    }

    public function test_row_with_only_default_quantity_is_ignored(): void
    {
        [$seller, $shop] = $this->sellerWithShop();

        // سطر أُضيف بزر «إضافة منتج» ولم يُملأ: الكمية 1 فقط
        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [
                ['product_name' => 'مفرش', 'quantity' => '1', 'unit_price' => '20', 'unit_cost' => '8'],
                ['product_name' => '', 'quantity' => '1', 'unit_price' => '', 'unit_cost' => ''],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertCount(1, Invoice::sole()->items);
    }

    public function test_create_page_offers_last_prices_from_counted_invoices(): void
    {
        [$seller, $shop] = $this->sellerWithShop();
        $other = User::factory()->create();
        $other->shops()->attach($shop);
        $admin = User::factory()->admin()->create();

        $sell = fn (User $user, string $price, string $cost) => $this->actingAs($user)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [['product_name' => 'مفرش', 'quantity' => '1', 'unit_price' => $price, 'unit_cost' => $cost]],
        ])->assertSessionHasNoErrors();

        $lastPrices = fn (User $user) => $this->actingAs($user)->get(route('invoices.create'))->inertiaProps('lastPrices');

        $this->assertSame([], (array) $lastPrices($seller));

        $sell($seller, '20', '8');
        $sell($seller, '22.50', '9');
        $sell($other, '30', '11');

        // البائع: آخر سعر من فواتيره هو، لا من فواتير زميله. المدير: آخر سعر في النظام
        $this->assertEquals(['مفرش' => ['unit_price' => 22.5, 'unit_cost' => 9]], $lastPrices($seller));
        $this->assertEquals(['مفرش' => ['unit_price' => 30, 'unit_cost' => 11]], $lastPrices($admin));

        // الفاتورة الملغاة لا يؤخذ منها سعر
        $latest = Invoice::where('user_id', $seller->id)->latest('id')->first();
        $this->actingAs($admin)->post(route('invoices.cancel', $latest));
        $this->assertEquals(['مفرش' => ['unit_price' => 20, 'unit_cost' => 8]], $lastPrices($seller));
    }

    public function test_validation_messages_agree_with_feminine_field_names(): void
    {
        [$seller, $shop] = $this->sellerWithShop();

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [['product_name' => 'مفرش', 'quantity' => '1', 'unit_price' => '20', 'unit_cost' => 'abc']],
        ])->assertSessionHasErrors(['items.0.unit_cost' => 'حقل التكلفة يجب أن يكون رقماً.']);
    }

    public function test_success_message_isolates_invoice_number(): void
    {
        [$seller, $shop] = $this->sellerWithShop();

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [['product_name' => 'مفرش', 'quantity' => '1', 'unit_price' => '20', 'unit_cost' => '8']],
        ])->assertSessionHas('success', 'تم حفظ الفاتورة رقم '."\u{2066}".now()->year.'-0001'."\u{2069}");
    }

    public function test_seller_cannot_sell_for_a_shop_he_is_not_linked_to(): void
    {
        [$seller] = $this->sellerWithShop();
        $otherShop = Shop::factory()->create();

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $otherShop->id,
            'items' => [['product_name' => 'x', 'quantity' => 1, 'unit_price' => 5, 'unit_cost' => 1]],
        ])->assertSessionHasErrors('shop_id');

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_inactive_shop_is_not_available(): void
    {
        [$seller, $shop] = $this->sellerWithShop();
        $shop->update(['is_active' => false]);

        // لا محل فعّال: صفحة الإنشاء تعرض رسالة «غير مربوط بأي محل فعّال» بدل النموذج
        $this->actingAs($seller)->get(route('invoices.create'))
            ->assertInertia(fn (Assert $page) => $page->component('invoices/Create')->has('shops', 0));
        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [['product_name' => 'x', 'quantity' => 1, 'unit_price' => 5, 'unit_cost' => 1]],
        ])->assertSessionHasErrors('shop_id');
    }

    public function test_validation_rejects_bad_input(): void
    {
        [$seller, $shop] = $this->sellerWithShop();

        $this->actingAs($seller)->post(route('invoices.store'), ['shop_id' => $shop->id, 'items' => []])
            ->assertSessionHasErrors('items');

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [['product_name' => '', 'quantity' => '0', 'unit_price' => 'abc', 'unit_cost' => '1.234']],
        ])->assertSessionHasErrors(['items.0.product_name', 'items.0.quantity', 'items.0.unit_price', 'items.0.unit_cost']);

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'discount' => '20',
            'items' => [['product_name' => 'x', 'quantity' => 1, 'unit_price' => 10, 'unit_cost' => 1]],
        ])->assertSessionHasErrors(['discount' => 'الخصم لا يمكن أن يكون أكبر من مجموع الفاتورة.']);
    }

    public function test_seller_ignores_admin_only_fields(): void
    {
        [$seller, $shop] = $this->sellerWithShop();
        $other = User::factory()->create();

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'user_id' => $other->id,
            'invoice_date' => '2020-01-01',
            'items' => [['product_name' => 'x', 'quantity' => 1, 'unit_price' => 10, 'unit_cost' => 1]],
        ]);

        $invoice = Invoice::sole();
        $this->assertSame($seller->id, $invoice->user_id);
        $this->assertSame(today()->toDateString(), $invoice->invoice_date->toDateString());
    }

    public function test_seller_sees_only_own_invoices_and_cannot_edit(): void
    {
        [$seller, $shop] = $this->sellerWithShop();
        $other = User::factory()->create();
        $other->shops()->attach($shop);

        $this->actingAs($other)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [['product_name' => 'منتج زميل', 'quantity' => 1, 'unit_price' => 10, 'unit_cost' => 1]],
        ]);
        $invoice = Invoice::sole();

        $this->actingAs($seller)->get(route('invoices.show', $invoice))->assertForbidden();
        $this->actingAs($seller)->get(route('invoices.print', $invoice))->assertForbidden();
        $this->actingAs($seller)->get(route('invoices.index'))->assertDontSee($invoice->number);

        $this->actingAs($other)->get(route('invoices.show', $invoice))->assertOk();
        $this->actingAs($other)->get(route('invoices.edit', $invoice))->assertForbidden();
        $this->actingAs($other)->post(route('invoices.cancel', $invoice))->assertForbidden();
    }

    public function test_admin_edits_cancels_and_restores_invoice(): void
    {
        [$seller, $shop] = $this->sellerWithShop();
        $admin = User::factory()->admin()->create();

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [['product_name' => 'a', 'quantity' => 1, 'unit_price' => 10, 'unit_cost' => 4]],
        ]);
        $invoice = Invoice::sole();

        $this->actingAs($admin)->put(route('invoices.update', $invoice), [
            'shop_id' => $shop->id,
            'user_id' => $seller->id,
            'invoice_date' => today()->subDay()->toDateString(),
            'items' => [
                ['product_name' => 'a', 'quantity' => 2, 'unit_price' => 10, 'unit_cost' => 4],
                ['product_name' => 'b', 'quantity' => 1, 'unit_price' => 5, 'unit_cost' => 2],
            ],
        ])->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame('25.00', $invoice->total);
        $this->assertSame('15.00', $invoice->profit);
        $this->assertSame(2, $invoice->items()->count());

        $this->actingAs($admin)->post(route('invoices.cancel', $invoice), ['cancel_reason' => 'خطأ'])->assertRedirect();
        $this->assertTrue($invoice->fresh()->isCancelled());
        $this->assertSame($admin->id, $invoice->fresh()->cancelled_by);

        $this->actingAs($admin)->post(route('invoices.restore', $invoice))->assertRedirect();
        $this->assertFalse($invoice->fresh()->isCancelled());
    }

    public function test_printed_invoice_hides_cost_and_profit(): void
    {
        [$seller, $shop] = $this->sellerWithShop();

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [['product_name' => 'مفرش', 'quantity' => 1, 'unit_price' => '99.00', 'unit_cost' => '37.77']],
        ]);
        $invoice = Invoice::sole();

        // بيانات صفحة Inertia كلها تصل للمتصفح (مضمّنة في HTML)، فالتكلفة والربح يجب ألا تُرسل أصلاً
        $this->actingAs($seller)->get(route('invoices.print', $invoice))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('invoices/Print')
                ->where('invoice.total', '99.00')
                ->where('invoice.items.0.unit_price', '99.00')
                ->missing('invoice.total_cost')
                ->missing('invoice.profit')
                ->missing('invoice.items.0.unit_cost')
                ->missing('invoice.items.0.line_cost')
                ->missing('invoice.items.0.line_profit')
                ->missing('invoice.commission'))
            ->assertDontSee('37.77')
            ->assertDontSee('61.23');

        // صفحة العرض الداخلية تُظهر التكلفة والربح للبائع
        $this->actingAs($seller)->get(route('invoices.show', $invoice))
            ->assertInertia(fn (Assert $page) => $page
                ->component('invoices/Show')
                ->where('invoice.total_cost', '37.77')
                ->where('invoice.profit', '61.23')
                ->where('invoice.items.0.unit_cost', '37.77'));
    }

    public function test_each_invoice_has_a_unique_code_that_verifies_it(): void
    {
        $seller = \App\Models\User::factory()->create();
        $shop = \App\Models\Shop::factory()->create();
        $seller->shops()->attach($shop);
        $uuid = '0d9c5b7e-1111-4222-8333-944455556666';
        $data = ['shop_id' => $shop->id, 'items' => [['product_name' => 'غطاء', 'quantity' => 1, 'unit_price' => '10', 'unit_cost' => '4']]];

        $this->actingAs($seller)->post(route('invoices.store'), $data + ['client_uuid' => $uuid])->assertSessionHasNoErrors();
        $this->actingAs($seller)->post(route('invoices.store'), $data)->assertSessionHasNoErrors();

        [$first, $second] = \App\Models\Invoice::orderBy('id')->get()->all();
        $this->assertSame(\App\Support\VerifyCode::fromUuid($uuid), $first->verify_code);
        $this->assertMatchesRegularExpression('/^\d{12}$/', $second->verify_code);
        $this->assertNotSame($first->verify_code, $second->verify_code);

        $this->actingAs($seller)->get(route('invoices.index'))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('invoices.data.0.verify_code', $second->verify_code));

        $other = \App\Models\User::factory()->create();
        $this->actingAs($other)->get(route('invoices.verify', ['code' => $first->verify_code]))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('invoices/Verify')
                ->where('invoice.number', $first->number)
                ->where('invoice.can_view', false)
                ->missing('invoice.profit'));
        $this->actingAs($other)->get(route('invoices.verify', ['code' => '000000000001']))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('invoice', null));
    }

    public function test_invoice_list_searches_everything_and_filters(): void
    {
        $admin = \App\Models\User::factory()->create(['role' => 'admin']);
        $shop = \App\Models\Shop::factory()->create(['name' => 'فرع الحميدية']);
        $make = fn (array $extra, string $product, string $price) => $this->actingAs($admin)->post(route('invoices.store'), $extra + [
            'invoice_date' => now()->toDateString(),
            'shop_id' => $shop->id,
            'user_id' => $admin->id,
            'items' => [['product_name' => $product, 'quantity' => 1, 'unit_price' => $price, 'unit_cost' => '1']],
        ])->assertSessionHasNoErrors();

        $make(['customer_name' => 'رنا', 'invoice_date' => now()->subYear()->toDateString()], 'مفرش مطرز', '132');
        $make(['customer_name' => 'سلمى', 'notes' => 'توصيل'], 'غطاء', '20');

        [$rana, $salma] = \App\Models\Invoice::orderBy('id')->get()->all();

        $expect = function (array $query, array $invoices) use ($admin) {
            $this->actingAs($admin)->get(route('invoices.index', $query))
                ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                    ->where('invoices.data', fn ($rows) => collect($rows)->pluck('number')->all() === collect($invoices)->pluck('number')->all()));
        };

        // البحث يشمل كل الفترات، وكل كلمة يجب أن تطابق
        $expect(['q' => 'رنا مطرز'], [$rana]);
        $expect(['q' => '١٣٢'], [$rana]);
        $expect(['q' => $rana->verify_code], [$rana]);
        $expect(['q' => 'توصيل'], [$salma]);
        $expect(['q' => 'رنا غطاء'], []);
        $expect(['q' => 'الحميدية'], [$salma, $rana]);
        $expect(['q' => 'رنا', 'period' => 'month'], []);
        $expect([], [$salma]);
        $expect(['period' => 'all', 'min_total' => '١٠٠'], [$rana]);
        $expect(['period' => 'all', 'max_total' => '50'], [$salma]);
        $expect(['period' => 'all', 'product' => 'غطاء'], [$salma]);
        $expect(['period' => 'all', 'sort' => 'total_desc'], [$rana, $salma]);
        $expect(['collection' => 'open'], []);
    }

    public function test_stock_per_shop_follows_adjustments_and_sales(): void
    {
        $admin = \App\Models\User::factory()->create(['role' => 'admin']);
        $shop = \App\Models\Shop::factory()->create();
        $other = \App\Models\Shop::factory()->create();

        $this->actingAs($admin)->post(route('products.store'), ['name' => 'مفرش', 'shop_id' => $shop->id, 'quantity' => '١٠'])->assertSessionHasNoErrors();
        $product = \App\Models\Product::firstOrFail();
        $stock = fn () => app(\App\Services\StockService::class)->balances([$product->id])[$product->id] ?? [];
        $sell = fn (int $shopId, int $quantity) => $this->actingAs($admin)->post(route('invoices.store'), [
            'shop_id' => $shopId,
            'user_id' => $admin->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['product_name' => 'مفرش', 'quantity' => $quantity, 'unit_price' => '10', 'unit_cost' => '4']],
        ])->assertSessionHasNoErrors();

        $this->travel(1)->minutes();
        $sell($shop->id, 3);
        $sell($other->id, 5); // محل بلا مخزون: لا يُتابَع
        $this->assertEquals([$shop->id => 7], $stock());

        $invoice = \App\Models\Invoice::orderBy('id')->firstOrFail();
        $this->actingAs($admin)->post(route('invoices.cancel', $invoice), ['cancel_reason' => 'خطأ']);
        $this->assertEquals([$shop->id => 10], $stock());

        $adjust = fn (array $data) => $this->actingAs($admin)->post(route('products.stock.store', $product), $data + ['shop_id' => $shop->id])->assertSessionHasNoErrors();
        $sell($shop->id, 2);
        $adjust(['type' => 'count', 'quantity' => '20']);
        $adjust(['type' => 'remove', 'quantity' => '4']);
        $this->assertEquals([$shop->id => 16], $stock());

        // تغيير الاسم لا يغيّر الموجود
        $this->actingAs($admin)->put(route('products.update', $product), ['name' => 'مفرش كبير'])->assertSessionHasNoErrors();
        $this->assertEquals([$shop->id => 16], $stock());

        $this->actingAs($admin)->get(route('products.index'))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('products.data.0.stock.0.quantity', 16));

        $seller = \App\Models\User::factory()->create();
        $this->actingAs($seller)->post(route('products.stock.store', $product), ['shop_id' => $shop->id, 'type' => 'add', 'quantity' => 1])->assertForbidden();
    }

    public function test_product_list_feeds_suggestions_without_restricting_invoices(): void
    {
        $admin = \App\Models\User::factory()->admin()->create();
        $seller = \App\Models\User::factory()->create();
        $shop = \App\Models\Shop::factory()->create();
        $seller->shops()->attach($shop);

        $this->actingAs($admin)->post(route('products.store'), ['name' => '  مفرش   شاي ', 'unit_price' => '١٤', 'unit_cost' => ''])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('products.store'), ['name' => 'مفرش شاي'])->assertSessionHasErrors('name');
        $this->actingAs($seller)->get(route('products.index'))->assertForbidden();

        $service = app(\App\Services\InvoiceService::class);
        $this->assertContains('مفرش شاي', $service->productSuggestions());
        $this->assertSame(['unit_price' => 14.0, 'listed' => ['unit_price']], $service->lastPrices($seller)['مفرش شاي']);

        $this->actingAs($seller)->post(route('invoices.store'), [
            'shop_id' => $shop->id,
            'items' => [['product_name' => 'منتج غير مضاف', 'quantity' => 1, 'unit_price' => '10', 'unit_cost' => '4']],
        ])->assertSessionHasNoErrors();
    }
}
