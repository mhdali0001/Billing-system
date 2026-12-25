<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Shop;
use App\Models\User;
use App\Models\Withdrawal;
use App\Support\DateRange;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** يفتح كل صفحات النظام ببيانات تجريبية ويتأكد أنها تعمل وتعرض صفحة Vue الصحيحة. */
class PagesRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    public function test_admin_pages_render(): void
    {
        $admin = User::where('username', 'admin')->sole();
        $shop = Shop::first();
        $invoice = Invoice::first();
        $seller = User::where('role', 'seller')->first();

        $pages = [
            [route('dashboard'), 'Dashboard'],
            [route('dashboard', ['shop_id' => $shop->id]), 'Dashboard'],
            [route('reports'), 'reports/Index'],
            [route('reports', ['shop_id' => $shop->id, 'period' => 'last_month']), 'reports/Index'],
            [route('invoices.index'), 'invoices/Index'],
            [route('invoices.index', ['q' => 'مفرش', 'status' => 'active', 'shop_id' => $shop->id]), 'invoices/Index'],
            [route('invoices.create'), 'invoices/Create'],
            [route('invoices.show', $invoice), 'invoices/Show'],
            [route('invoices.print', $invoice), 'invoices/Print'],
            [route('invoices.edit', $invoice), 'invoices/Edit'],
            [route('shops.index'), 'shops/Index'],
            [route('shops.create'), 'shops/Form'],
            [route('shops.show', $shop), 'shops/Show'],
            [route('shops.edit', $shop), 'shops/Form'],
            [route('users.index'), 'users/Index'],
            [route('users.create'), 'users/Form'],
            [route('users.edit', $seller), 'users/Form'],
            [route('expenses.index'), 'expenses/Index'],
            [route('expenses.index', ['shop_id' => 'general']), 'expenses/Index'],
            [route('expenses.create'), 'expenses/Form'],
            [route('expenses.edit', Expense::first()), 'expenses/Form'],
            [route('expense-categories.index'), 'expenses/Categories'],
            [route('withdrawals.index'), 'withdrawals/Index'],
            [route('withdrawals.create'), 'withdrawals/Form'],
            [route('owner-withdrawals.index'), 'owner-withdrawals/Index'],
            [route('owner-withdrawals.create'), 'owner-withdrawals/Form'],
            [route('owner-withdrawals.edit', Withdrawal::first()), 'owner-withdrawals/Form'],
            [route('account.password'), 'account/Password'],
        ];

        foreach (array_keys(DateRange::PERIODS) as $period) {
            $pages[] = [route('dashboard', ['period' => $period, 'from' => '2026-01-01', 'to' => '2026-02-15']), 'Dashboard'];
        }

        foreach ($pages as [$url, $component]) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component($component));
        }
    }

    public function test_seller_pages_render(): void
    {
        $seller = User::where('username', 'layla')->sole();
        $invoice = $seller->invoices()->first();

        foreach ([
            [route('invoices.create'), 'invoices/Create'],
            [route('invoices.index'), 'invoices/Index'],
            [route('invoices.show', $invoice), 'invoices/Show'],
            [route('invoices.print', $invoice), 'invoices/Print'],
            [route('seller.summary'), 'seller/Summary'],
            [route('expenses.index'), 'expenses/Index'],
            [route('expenses.create'), 'expenses/Form'],
            [route('account.password'), 'account/Password'],
        ] as [$url, $component]) {
            $this->actingAs($seller)->get($url)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component($component));
        }

        // البائعة مربوطة بمحلين، فتظهر قائمة اختيار المحل (لا محل محدد مسبقاً)
        $this->actingAs($seller)->get(route('invoices.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('shops', 2)
                ->where('defaults.shop_id', ''));
    }
}
