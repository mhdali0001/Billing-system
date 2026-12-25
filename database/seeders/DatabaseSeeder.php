<?php

namespace Database\Seeders;

use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * البيانات الأساسية: حساب المدير الأول وأنواع المصاريف.
 * كلمة مرور المدير من ADMIN_PASSWORD في ملف .env، ويجب تغييرها بعد أول دخول.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'المدير',
                'role' => User::ROLE_ADMIN,
                'is_active' => true,
                // ADMIN_PASSWORD= الفارغة في .env لا تُنشئ مديراً بلا كلمة مرور
                'password' => env('ADMIN_PASSWORD') ?: 'damas2026',
            ],
        );

        foreach (['إيجار', 'رواتب', 'كهرباء وماء', 'إنترنت واتصالات', 'مواصلات وشحن', 'صيانة', 'تغليف وأكياس', 'أخرى'] as $name) {
            ExpenseCategory::query()->firstOrCreate(['name' => $name]);
        }
    }
}
