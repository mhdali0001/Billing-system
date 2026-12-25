<?php

namespace Database\Seeders;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Shop;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\InvoiceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * بيانات تجريبية للاطلاع على النظام فقط:
 *   php artisan db:seed --class=DemoSeeder
 * لمسحها والبدء من جديد:
 *   php artisan migrate:fresh --seed
 */
class DemoSeeder extends Seeder
{
    public function run(InvoiceService $invoices): void
    {
        $this->call(DatabaseSeeder::class);

        $admin = User::query()->where('username', 'admin')->firstOrFail();

        $hamidiya = Shop::query()->firstOrCreate(['name' => 'فرع الحميدية'], ['address' => 'سوق الحميدية', 'phone' => '011 000 0001']);
        $babtouma = Shop::query()->firstOrCreate(['name' => 'فرع باب توما'], ['address' => 'باب توما، الشارع الرئيسي', 'phone' => '011 000 0002']);

        $sellers = collect([
            ['سامر الخطيب', 'samer', [$hamidiya->id]],
            ['ليلى الحلبي', 'layla', [$hamidiya->id, $babtouma->id]],
            ['رامي الشامي', 'rami', [$babtouma->id]],
        ])->map(function (array $s) {
            $user = User::query()->firstOrCreate(
                ['username' => $s[1]],
                ['name' => $s[0], 'role' => User::ROLE_SELLER, 'is_active' => true, 'password' => 'password'],
            );
            $user->shops()->syncWithoutDetaching($s[2]);

            return $user->load('shops');
        });

        $products = [
            ['جلالة طاولة دائرية قاشاني', 18, 9.5],
            ['مفرش سفرة مستطيل 8 كراسي', 42, 24],
            ['مفرش سفرة 6 كراسي', 35, 19],
            ['طقم مخدات دمشقي (3 قطع)', 27, 13],
            ['مخدة كبيرة نقشة الياسمين', 12, 5.5],
            ['جلالة طاولة صغيرة', 9, 4],
            ['مفارش كراسي (طقم 4)', 22, 11],
            ['شرشف كنبة', 30, 16],
            ['مناديل قماش (6 قطع)', 8, 3.2],
            ['مفرش طاولة شاي', 14, 6.5],
        ];

        mt_srand(2026);
        $today = CarbonImmutable::today();

        for ($day = 75; $day >= 0; $day--) {
            $date = $today->subDays($day);
            $count = mt_rand(0, 4);

            for ($n = 0; $n < $count; $n++) {
                $seller = $sellers->random();
                $shop = $seller->shops->random();
                $items = [];

                foreach ((array) array_rand($products, mt_rand(1, 3)) as $index) {
                    [$name, $price, $cost] = $products[$index];
                    $items[] = [
                        'product_name' => $name,
                        'quantity' => mt_rand(1, 3),
                        'unit_price' => $price + mt_rand(-2, 3),
                        'unit_cost' => $cost,
                    ];
                }

                $invoices->create([
                    'shop_id' => $shop->id,
                    'user_id' => $seller->id,
                    'invoice_date' => $date->toDateString(),
                    'customer_name' => mt_rand(0, 2) ? null : 'زبون '.mt_rand(10, 99),
                    'discount' => mt_rand(0, 4) === 0 ? mt_rand(1, 5) : 0,
                    'items' => $items,
                ], $seller);
            }
        }

        $rent = ExpenseCategory::query()->where('name', 'إيجار')->first();
        $power = ExpenseCategory::query()->where('name', 'كهرباء وماء')->first();
        $other = ExpenseCategory::query()->where('name', 'تغليف وأكياس')->first();

        foreach ([2, 1, 0] as $monthsAgo) {
            $month = $today->subMonthsNoOverflow($monthsAgo)->startOfMonth();
            foreach ([$hamidiya, $babtouma] as $shop) {
                Expense::query()->create(['shop_id' => $shop->id, 'expense_category_id' => $rent->id, 'amount' => $shop->is($hamidiya) ? 250 : 200, 'expense_date' => $month->toDateString(), 'description' => 'إيجار الشهر', 'created_by' => $admin->id]);
                Expense::query()->create(['shop_id' => $shop->id, 'expense_category_id' => $power->id, 'amount' => mt_rand(25, 45), 'expense_date' => $month->addDays(9)->min($today)->toDateString(), 'created_by' => $admin->id]);
            }
            Expense::query()->create(['shop_id' => null, 'expense_category_id' => $other->id, 'amount' => 40, 'expense_date' => $month->addDays(4)->min($today)->toDateString(), 'description' => 'أكياس مطبوعة بالشعار للفرعين', 'created_by' => $admin->id]);
            Withdrawal::query()->create(['shop_id' => $hamidiya->id, 'amount' => 150, 'withdrawal_date' => $month->addDays(14)->min($today)->toDateString(), 'recipient' => 'المالك', 'reason' => 'سحب شخصي', 'created_by' => $admin->id]);
        }

        $this->call(DemoFeaturesSeeder::class);
    }
}
