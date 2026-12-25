<?php

namespace Tests\Feature;

use App\Models\SalaryEntry;
use App\Models\SalaryPayout;
use App\Models\User;
use App\Services\FinanceReport;
use App\Services\SalaryService;
use App\Support\DateRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** رواتب البائعين: يحددها المدير، تُستحق بعد كل فترة، ويسحب البائع من رصيده. */
class SalaryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-03-01 10:00');
        $this->admin = User::factory()->admin()->create();
        $this->seller = User::factory()->create();
    }

    private function setSalary(string $amount, string $type, string $from = '2026-03-01'): void
    {
        $this->actingAs($this->admin)->put(route('salaries.update', $this->seller), [
            'salary_amount' => $amount,
            'salary_type' => $type,
            'salary_starts_on' => $from,
        ])->assertSessionHasNoErrors();
    }

    private function balance(): float
    {
        app(SalaryService::class)->accrue($this->seller->refresh());

        return app(SalaryService::class)->balance($this->seller)['balance'];
    }

    public function test_weekly_salary_accrues_only_after_each_completed_week(): void
    {
        $this->setSalary('٥٠', 'weekly');

        $this->travelTo('2026-03-07 23:00');
        $this->assertEquals(0.0, $this->balance());

        $this->travelTo('2026-03-15 09:00');
        $this->assertEquals(100.0, $this->balance());
        $this->assertEquals(100.0, $this->balance()); // لا تكرار
        $this->assertSame(2, SalaryEntry::count());
    }

    public function test_monthly_salary_and_changing_it_keeps_old_periods(): void
    {
        $this->setSalary('300', 'monthly');

        $this->travelTo('2026-04-01 09:00');
        $this->setSalary('400', 'monthly');

        $this->travelTo('2026-05-01 09:00');
        $this->assertEquals(700.0, $this->balance());
    }

    public function test_switching_type_does_not_pay_the_same_days_twice(): void
    {
        $this->setSalary('300', 'monthly');

        $this->travelTo('2026-04-10 09:00');
        $this->setSalary('70', 'weekly', '2026-03-01');

        $this->travelTo('2026-04-15 09:00');
        $this->assertEquals(440.0, $this->balance()); // آذار + أسبوعان يبدآن 1 نيسان
    }

    public function test_seller_withdraws_from_salary_but_not_more_than_balance(): void
    {
        $this->setSalary('50', 'weekly');
        $this->travelTo('2026-03-08 09:00');

        $this->actingAs($this->seller)->post(route('salary.withdraw'), ['amount' => '50.01'])
            ->assertSessionHasErrors('amount');
        $this->actingAs($this->seller)->post(route('salary.withdraw'), ['amount' => '٣٠'])
            ->assertSessionHasNoErrors();

        $this->assertEquals(20.0, $this->balance());

        $this->actingAs($this->seller)->get(route('salary.mine'))->assertInertia(fn (Assert $page) => $page
            ->component('salaries/Show')
            ->where('canManage', false)
            ->where('totals.balance', 20)
            ->has('payouts', 1));

        $this->actingAs($this->admin)->delete(route('salary-payouts.destroy', SalaryPayout::sole()));
        $this->assertEquals(50.0, $this->balance());
    }

    public function test_salaries_are_deducted_from_overall_net_profit(): void
    {
        $this->setSalary('50', 'weekly');
        $this->travelTo('2026-03-08 09:00');

        $summary = app(FinanceReport::class)->summary(DateRange::forPeriod('month'));

        $this->assertEquals(50.0, $summary['salaries']);
        $this->assertEquals(-50.0, $summary['net_profit']);
    }

    public function test_no_salary_for_the_time_an_account_was_disabled(): void
    {
        $this->setSalary('50', 'weekly');

        $this->travelTo('2026-03-08 09:00');
        $this->actingAs($this->admin)->patch(route('users.toggle', $this->seller));
        $this->travelTo('2026-03-29 09:00');
        $this->actingAs($this->admin)->patch(route('users.toggle', $this->seller));

        $this->assertEquals(50.0, $this->balance());
    }

    public function test_only_admin_manages_salaries(): void
    {
        $this->actingAs($this->seller)->get(route('salaries.index'))->assertForbidden();
        $this->actingAs($this->seller)->put(route('salaries.update', $this->seller), [])->assertForbidden();
        $this->actingAs($this->admin)->get(route('salaries.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('salaries.show', $this->seller))->assertOk();
    }

    public function test_syrian_pound_salary_is_withdrawn_at_the_entered_rate(): void
    {
        $this->actingAs($this->admin)->put(route('salaries.update', $this->seller), [
            'salary_amount' => '١٥٠٠٠٠٠', 'salary_type' => 'weekly', 'salary_starts_on' => '2026-03-01', 'salary_currency' => 'SYP',
        ])->assertSessionHasNoErrors();
        $this->travelTo('2026-03-08 09:00');
        $data = ['user_id' => $this->seller->id, 'paid_on' => '2026-03-08', 'currency' => 'SYP'];

        $this->actingAs($this->admin)->post(route('withdrawals.store'), $data + ['amount' => '1000000'])->assertSessionHasErrors('exchange_rate');
        $this->actingAs($this->admin)->post(route('withdrawals.store'), $data + ['amount' => '1500001', 'exchange_rate' => '10000'])->assertSessionHasErrors('amount');
        $this->actingAs($this->admin)->post(route('withdrawals.store'), $data + ['amount' => '1000000', 'exchange_rate' => '١٠٠٠٠'])->assertSessionHasNoErrors();

        $balance = app(SalaryService::class)->balance($this->seller);
        $this->assertEquals(500000.0, $balance['balance_syp']);
        $this->assertEquals(0.0, $balance['balance']);
        $this->assertSame('100.00', SalaryPayout::sole()->amount);
        $this->assertEquals(100.0, app(FinanceReport::class)->summary(DateRange::forPeriod('month'))['salaries']);
        $this->actingAs($this->seller)->get(route('salary.mine'))->assertOk();
    }
}
