<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * منتجات تجريبية لصفحة «المنتجات» (لا تُكرَّر ولا تغيّر منتجاً موجوداً):
 *   php artisan db:seed --class=DemoProductsSeeder
 */
class DemoProductsSeeder extends Seeder
{
    public function run(): void
    {
        // [الاسم، سعر البيع، التكلفة] بالدولار. الأسماء الأولى تطابق فواتير DemoSeeder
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
            ['مفرش سفرة 12 كرسي', 58, 33],
            ['رانر طاولة مطرّز', 16, 7],
            ['غطاء مخدة قاشاني', 7, 2.8],
            ['طقم صواني قماشية (قطعتان)', 11, 5],
            ['ستارة مطبخ دمشقية', 20, 10.5],
            // بلا سعر أو تكلفة: الحقلان اختياريان
            ['مفرش حسب الطلب', null, null],
        ];

        foreach ($products as [$name, $price, $cost]) {
            Product::query()->firstOrCreate(['name' => $name], ['unit_price' => $price, 'unit_cost' => $cost]);
        }
    }
}
