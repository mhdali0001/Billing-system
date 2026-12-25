<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Shop;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_seller_cannot_open_admin_pages(): void
    {
        $seller = User::factory()->create();

        // المصاريف (القائمة والإضافة) مفتوحة للبائع لمحلاته؛ انظر SellerExpenseTest
        foreach (['dashboard', 'reports', 'shops.index', 'users.index', 'withdrawals.index', 'owner-withdrawals.index', 'expense-categories.index'] as $route) {
            $this->actingAs($seller)->get(route($route))->assertForbidden();
        }
    }

    public function test_admin_creates_shop_and_links_sellers(): void
    {
        $admin = User::factory()->admin()->create();
        $s1 = User::factory()->create();
        $s2 = User::factory()->create();

        $this->actingAs($admin)->post(route('shops.store'), [
            'name' => 'فرع الحميدية',
            'is_active' => '1',
            'user_ids' => [$s1->id, $s2->id],
        ])->assertRedirect();

        $shop = Shop::sole();
        $this->assertTrue($shop->is_active);
        $this->assertEqualsCanonicalizing([$s1->id, $s2->id], $shop->users()->pluck('users.id')->all());
    }

    public function test_admin_creates_seller_with_shops(): void
    {
        $admin = User::factory()->admin()->create();
        $shop = Shop::factory()->create();

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'ليلى',
            'username' => 'layla',
            'role' => 'seller',
            'password' => 'pass1234',
            'is_active' => '1',
            'shop_ids' => [$shop->id],
        ])->assertRedirect(route('users.index'));

        $layla = User::where('username', 'layla')->sole();
        $this->assertTrue($layla->isSeller());
        $this->assertSame([$shop->id], $layla->shops()->pluck('shops.id')->all());

        $this->post('/logout');
        $this->post('/login', ['username' => 'layla', 'password' => 'pass1234']);
        $this->assertAuthenticatedAs($layla);
    }

    public function test_user_with_invoices_cannot_be_deleted_but_can_be_deactivated(): void
    {
        $admin = User::factory()->admin()->create();
        $seller = User::factory()->create();
        $shop = Shop::factory()->create();
        app(InvoiceService::class)->create([
            'shop_id' => $shop->id, 'user_id' => $seller->id, 'invoice_date' => today()->toDateString(),
            'items' => [['product_name' => 'x', 'quantity' => 1, 'unit_price' => 1, 'unit_cost' => 0]],
        ], $seller);

        $this->actingAs($admin)->delete(route('users.destroy', $seller))->assertSessionHas('error');
        $this->assertModelExists($seller);

        $this->actingAs($admin)->patch(route('users.toggle', $seller));
        $this->assertFalse($seller->fresh()->is_active);

        $this->actingAs($admin)->delete(route('shops.destroy', $shop))->assertSessionHas('error');
        $this->assertModelExists($shop);
    }

    public function test_user_without_invoices_can_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $seller = User::factory()->create();
        $shop = Shop::factory()->create();

        $this->actingAs($admin)->delete(route('users.destroy', $seller))->assertSessionHas('success');
        $this->assertModelMissing($seller);

        $this->actingAs($admin)->delete(route('shops.destroy', $shop))->assertSessionHas('success');
        $this->assertModelMissing($shop);
    }

    public function test_admin_cannot_lock_himself_out(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->patch(route('users.toggle', $admin))->assertSessionHas('error');
        $this->actingAs($admin)->delete(route('users.destroy', $admin))->assertSessionHas('error');
        $this->actingAs($admin)->put(route('users.update', $admin), [
            'name' => $admin->name, 'username' => $admin->username, 'role' => 'seller', 'is_active' => '1',
        ])->assertSessionHas('error');

        $this->assertTrue($admin->fresh()->isAdmin());
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_expenses_and_withdrawals_are_recorded(): void
    {
        $admin = User::factory()->admin()->create();
        $shop = Shop::factory()->create();
        $category = ExpenseCategory::create(['name' => 'إيجار']);

        $this->actingAs($admin)->post(route('expenses.store'), [
            'shop_id' => $shop->id, 'expense_category_id' => $category->id, 'amount' => '٢٥٠', 'expense_date' => today()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('expenses.store'), [
            'shop_id' => '', 'expense_category_id' => $category->id, 'amount' => '40.5', 'expense_date' => today()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('owner-withdrawals.store'), [
            'amount' => '100', 'withdrawal_date' => today()->toDateString(), 'recipient' => 'المالك',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('expenses', ['shop_id' => $shop->id, 'amount' => 250]);
        $this->assertDatabaseHas('expenses', ['shop_id' => null, 'amount' => 40.5]);
        $this->assertDatabaseHas('withdrawals', ['shop_id' => null, 'amount' => 100, 'created_by' => $admin->id]);

        // رقم السحوبات في لوحة التحكم والتقارير = سحوبات المالك فقط (سحوبات الرواتب محسوبة ضمن الرواتب)
        foreach (['dashboard', 'reports'] as $route) {
            $this->actingAs($admin)->get(route($route))
                ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('summary.withdrawals', 100));
        }

        $this->actingAs($admin)->delete(route('expense-categories.destroy', $category))->assertSessionHas('error');
    }

    public function test_owner_withdrawals_suggest_previous_names_and_total_them(): void
    {
        $admin = User::factory()->admin()->create();
        foreach ([['أبو سامر', 100, 3], ['أم ليلى', 250, 1], ['أبو سامر', 40, 2]] as [$name, $amount, $daysAgo]) {
            $this->actingAs($admin)->post(route('owner-withdrawals.store'), [
                'recipient' => $name, 'amount' => (string) $amount, 'withdrawal_date' => today()->subDays($daysAgo)->toDateString(),
            ])->assertSessionHasNoErrors();
        }

        // الأحدث استعمالاً أولاً، وبلا تكرار
        $this->actingAs($admin)->get(route('owner-withdrawals.create'))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('recipients', ['أم ليلى', 'أبو سامر']));

        // المجموع حسب الساحب يبقى كاملاً حتى مع البحث عن اسم
        $this->actingAs($admin)->get(route('owner-withdrawals.index', ['period' => 'all', 'q' => 'ليلى']))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('total', 250)
                ->where('byRecipient.0', ['name' => 'أم ليلى', 'total' => 250, 'records' => 1])
                ->where('byRecipient.1', ['name' => 'أبو سامر', 'total' => 140, 'records' => 2]));
    }

    public function test_salary_withdrawals_page_pays_sellers_only_up_to_their_balance(): void
    {
        $admin = \App\Models\User::factory()->admin()->create();
        $seller = \App\Models\User::factory()->create();
        $seller->forceFill(['salary_amount' => 50, 'salary_type' => 'weekly', 'salary_starts_on' => today()->subWeek()])->save();
        $data = ['user_id' => $seller->id, 'paid_on' => today()->toDateString()];

        $this->actingAs($admin)->post(route('withdrawals.store'), $data + ['amount' => '60'])->assertSessionHasErrors('amount');
        $this->actingAs($admin)->post(route('withdrawals.store'), $data + ['amount' => '٢٠'])->assertSessionHasNoErrors();

        $this->actingAs($admin)->get(route('withdrawals.index'))->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('withdrawals/Index')
            ->has('payouts.data', 1)
            ->where('total', 20)
            ->where('due', 30));

        // رقم السحوبات في لوحة التحكم والتقارير = سحوبات المالك فقط (سحوبات الرواتب محسوبة ضمن الرواتب)
        foreach (['dashboard', 'reports'] as $route) {
            $this->actingAs($admin)->get(route($route))
                ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('summary.withdrawals', 0));
        }
        $this->actingAs($seller)->get(route('withdrawals.index'))->assertForbidden();
    }
}
