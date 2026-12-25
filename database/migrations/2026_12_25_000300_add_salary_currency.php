<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * رواتب بالليرة السورية: لكل راتب عملته. سحب الليرة يحفظ المبلغ بالليرة وسعر الصرف،
 * و amount يبقى دائماً بالدولار.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('salary_currency', 3)->default('USD')->after('salary_type');
        });
        Schema::table('salary_entries', function (Blueprint $table) {
            $table->string('currency', 3)->default('USD')->after('type');
        });
        Schema::table('salary_payouts', function (Blueprint $table) {
            $table->string('currency', 3)->default('USD')->after('user_id');
            $table->decimal('syp_amount', 14, 2)->nullable()->after('amount');
            // كم ليرة للدولار الواحد وقت السحب
            $table->decimal('exchange_rate', 12, 2)->nullable()->after('syp_amount');
        });
    }

    public function down(): void
    {
        Schema::table('salary_payouts', fn (Blueprint $table) => $table->dropColumn(['currency', 'syp_amount', 'exchange_rate']));
        Schema::table('salary_entries', fn (Blueprint $table) => $table->dropColumn('currency'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('salary_currency'));
    }
};
