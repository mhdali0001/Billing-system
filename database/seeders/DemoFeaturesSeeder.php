<?php

namespace Database\Seeders;

use App\Models\Invoice;
use App\Models\User;
use App\Services\InstallmentService;
use App\Services\InvoiceService;
use App\Services\SalaryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * بيانات تجريبية للأقساط والرواتب، تُضاف فوق الموجود دون تكرار:
 *   php artisan db:seed --class=DemoFeaturesSeeder
 * تعتمد على بائعي DemoSeeder (samer, layla, rami).
 */
class DemoFeaturesSeeder extends Seeder
{
    private const MARK = 'بيانات تجريبية';

    public function run(InvoiceService $invoices, InstallmentService $installments, SalaryService $salaries): void
    {
        $sellers = User::query()->active()->whereIn('username', ['samer', 'layla', 'rami', 'seller1'])->with('shops')->get()->keyBy('username');
        $today = CarbonImmutable::today();

        // [البائع، النسبة، الراتب، نوعه، منذ كم يوماً، ما سحبه]
        foreach ([['samer', 10, 60, 'weekly', 35, 100], ['layla', 8, 300, 'monthly', 70, 250], ['rami', 10, 50, 'weekly', 21, 0], ['seller1', 10, 250, 'monthly', 40, 0]] as [$name, $rate, $salary, $type, $days, $withdrawn]) {
            $seller = $sellers->get($name);
            if (! $seller || (float) $seller->salary_amount > 0) {
                continue;
            }
            if ((float) $seller->commission_rate <= 0) {
                $seller->forceFill(['commission_rate' => $rate])->save();
            }
            $salaries->configure($seller, $salary, $type, $today->subDays($days)->toDateString());
            if ($withdrawn > 0 && $salaries->balance($seller)['balance'] >= $withdrawn) {
                $salaries->payout($seller, (string) $withdrawn, self::MARK, $seller);
            }
        }

        if (Invoice::query()->where('notes', self::MARK)->exists()) {
            return;
        }

        // [البائع، الزبون، المنتج، الكمية، السعر، التكلفة، منذ كم يوماً، الدفعة الأولى، الأقساط، الدورية، الدفعات [منذ كم يوماً، المبلغ]]
        $sales = [
            ['samer', 'أم أحمد', 'مفرش سفرة مستطيل 8 كراسي', 4, 42, 24, 70, 48, 4, 'weekly', [[60, 30], [50, 30]]],
            ['layla', 'أبو خالد', 'طقم مخدات دمشقي (3 قطع)', 5, 27, 13, 45, 35, 4, 'monthly', [[14, 25]]],
            ['rami', 'سناء', 'مفرش سفرة 6 كراسي', 3, 35, 19, 30, 25, 5, 'weekly', []],
            ['samer', 'هدى', 'شرشف كنبة', 4, 30, 16, 14, 30, 3, 'monthly', []],
            ['layla', 'رنا', 'مفارش كراسي (طقم 4)', 3, 22, 11, 21, 26, 2, 'weekly', [[13, 20], [6, 20]]],
            ['rami', 'أبو يزن', 'جلالة طاولة دائرية قاشاني', 6, 18, 9.5, 5, 18, 3, 'monthly', []],
        ];

        foreach ($sales as $i => [$name, $customer, $product, $quantity, $price, $cost, $days, $down, $count, $frequency, $payments]) {
            $seller = $sellers->get($name);
            if (! $seller || $seller->shops->isEmpty()) {
                continue;
            }
            $date = $today->subDays($days);
            $invoice = $invoices->create([
                'shop_id' => $seller->shops->first()->id,
                'user_id' => $seller->id,
                'invoice_date' => $date->toDateString(),
                'customer_name' => $customer,
                'customer_phone' => '0900 000 00'.($i + 1),
                'notes' => self::MARK,
                'payment_type' => Invoice::PAYMENT_INSTALLMENT,
                'down_payment' => $down,
                'installments_count' => $count,
                'installment_frequency' => $frequency,
                'first_due_date' => ($frequency === 'weekly' ? $date->addWeek() : $date->addMonthNoOverflow())->toDateString(),
                'items' => [['product_name' => $product, 'quantity' => $quantity, 'unit_price' => $price, 'unit_cost' => $cost]],
            ], $seller);

            foreach ($payments as [$ago, $amount]) {
                $installments->pay($invoice, (string) $amount, $today->subDays($ago)->toDateString(), null, $seller);
            }
        }
    }
}
