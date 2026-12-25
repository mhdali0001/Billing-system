<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Shop;
use App\Models\User;
use App\Services\FinanceReport;
use App\Support\DateRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** البائع يسجّل مصاريف محلاته بتاريخ اليوم ويرى ما سجّله فقط؛ التعديل والحذف للمدير. */
class SellerExpenseTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Shop $shop;

    private ExpenseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = User::factory()->create();
        $this->shop = Shop::factory()->create();
        $this->seller->shops()->attach($this->shop);
        $this->category = ExpenseCategory::create(['name' => 'تغليف وأكياس']);
    }

    public function test_seller_records_expense_for_own_shop_dated_today(): void
    {
        $this->actingAs($this->seller)->get(route('expenses.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('expenses/Form')
                ->where('canManage', false)
                ->has('shops', 1)
                ->where('defaults.shop_id', $this->shop->id));

        $this->actingAs($this->seller)->post(route('expenses.store'), [
            'shop_id' => $this->shop->id,
            'expense_category_id' => $this->category->id,
            'amount' => '١٢٫٥',
            'expense_date' => '2020-01-01', // يُتجاهل: البائع يسجّل بتاريخ اليوم
            'description' => 'أكياس',
        ])->assertRedirect(route('expenses.index'))->assertSessionHas('success');

        $expense = Expense::sole();
        $this->assertSame($this->shop->id, $expense->shop_id);
        $this->assertSame('12.50', $expense->amount);
        $this->assertSame(today()->toDateString(), $expense->expense_date->toDateString());
        $this->assertSame($this->seller->id, $expense->created_by);

        // يدخل في حسابات المحل كأي مصروف
        $this->assertEquals(12.5, app(FinanceReport::class)->summary(DateRange::forPeriod('today'), $this->shop->id)['expenses']);
    }

    public function test_seller_cannot_record_general_or_other_shop_expenses(): void
    {
        $other = Shop::factory()->create();
        $inactive = Shop::factory()->create(['is_active' => false]);
        $this->seller->shops()->attach($inactive);

        foreach (['', $other->id, $inactive->id] as $shopId) {
            $this->actingAs($this->seller)->post(route('expenses.store'), [
                'shop_id' => $shopId,
                'expense_category_id' => $this->category->id,
                'amount' => 10,
            ])->assertSessionHasErrors('shop_id');
        }

        $this->assertSame(0, Expense::count());
    }

    public function test_seller_sees_only_expenses_they_recorded(): void
    {
        $admin = User::factory()->admin()->create();
        $colleague = User::factory()->create();
        $colleague->shops()->attach($this->shop);
        $today = today()->toDateString();

        $mine = Expense::create(['shop_id' => $this->shop->id, 'expense_category_id' => $this->category->id, 'amount' => 5, 'expense_date' => $today, 'created_by' => $this->seller->id]);
        Expense::create(['shop_id' => $this->shop->id, 'expense_category_id' => $this->category->id, 'amount' => 250, 'expense_date' => $today, 'created_by' => $admin->id]);
        Expense::create(['shop_id' => $this->shop->id, 'expense_category_id' => $this->category->id, 'amount' => 7, 'expense_date' => $today, 'created_by' => $colleague->id]);
        Expense::create(['shop_id' => null, 'expense_category_id' => $this->category->id, 'amount' => 40, 'expense_date' => $today, 'created_by' => $admin->id]);

        $this->actingAs($this->seller)->get(route('expenses.index', ['shop_id' => 'general']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('expenses/Index')
                ->where('canManage', false)
                ->where('total', 5)
                ->has('expenses.data', 1)
                ->where('expenses.data.0.id', $mine->id)
                ->where('expenses.data.0.recorded_by', null)
                ->where('filters.shop_id', '')
                ->has('shops', 1));

        // المدير يرى الكل ومن سجّل كل مصروف
        $this->actingAs($admin)->get(route('expenses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', true)
                ->has('expenses.data', 4)
                ->where('total', 302)
                ->where('expenses.data.3.recorded_by', $this->seller->name)
                ->where('expenses.data.3.by_seller', true));
    }

    public function test_seller_cannot_edit_or_delete_expenses_even_own(): void
    {
        $expense = Expense::create(['shop_id' => $this->shop->id, 'expense_category_id' => $this->category->id, 'amount' => 5, 'expense_date' => today()->toDateString(), 'created_by' => $this->seller->id]);

        $this->actingAs($this->seller)->get(route('expenses.edit', $expense))->assertForbidden();
        $this->actingAs($this->seller)->put(route('expenses.update', $expense), [
            'shop_id' => $this->shop->id, 'expense_category_id' => $this->category->id, 'amount' => 1, 'expense_date' => today()->toDateString(),
        ])->assertForbidden();
        $this->actingAs($this->seller)->delete(route('expenses.destroy', $expense))->assertForbidden();
        $this->actingAs($this->seller)->post(route('expense-categories.store'), ['name' => 'جديد'])->assertForbidden();

        $this->assertSame('5.00', $expense->fresh()->amount);
    }

    public function test_seller_with_several_shops_must_choose(): void
    {
        $second = Shop::factory()->create();
        $this->seller->shops()->attach($second);

        $this->actingAs($this->seller)->get(route('expenses.create'))
            ->assertInertia(fn (Assert $page) => $page->has('shops', 2)->where('defaults.shop_id', ''));

        $this->actingAs($this->seller)->post(route('expenses.store'), [
            'expense_category_id' => $this->category->id,
            'amount' => 10,
        ])->assertSessionHasErrors('shop_id');
    }

    public function test_save_and_add_another_returns_to_the_form_with_the_same_shop(): void
    {
        $this->actingAs($this->seller)->post(route('expenses.store'), [
            'shop_id' => $this->shop->id,
            'expense_category_id' => $this->category->id,
            'amount' => '8',
            'add_another' => true,
        ])->assertRedirect(route('expenses.create', ['shop_id' => $this->shop->id]))->assertSessionHas('success');

        $this->assertSame(1, Expense::count());
    }

    public function test_create_form_shows_only_the_sellers_recent_expenses(): void
    {
        $base = ['shop_id' => $this->shop->id, 'expense_category_id' => $this->category->id, 'expense_date' => today()->toDateString()];
        $mine = Expense::create($base + ['amount' => 5, 'description' => 'أكياس', 'created_by' => $this->seller->id]);
        Expense::create($base + ['amount' => 90, 'description' => 'إيجار سري', 'created_by' => null]);

        $this->actingAs($this->seller)->get(route('expenses.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('recent', 1)
                ->where('recent.0.id', $mine->id)
                ->where('monthTotal', 5)
                ->where('descriptions', ['أكياس']));
    }
}
