<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * رواتب البائعين: راتب أسبوعي أو شهري يحدده المدير، يُستحق بعد اكتمال كل فترة،
 * وسحوبات البائع من رصيده (الرواتب + العمولات).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('salary_amount', 12, 2)->default(0)->after('commission_rate');
            $table->string('salary_type', 10)->default('monthly')->after('salary_amount');
            // بداية أول فترة بالراتب الحالي
            $table->date('salary_starts_on')->nullable()->after('salary_type');
            // ما قبل هذا التاريخ احتُسب (أو أُسقط) ولا يُحتسب مرة ثانية
            $table->date('salary_accrued_until')->nullable()->after('salary_starts_on');
        });

        Schema::create('salary_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 10);
            $table->date('period_start');
            $table->date('period_end')->index();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->unique(['user_id', 'period_start']);
        });

        Schema::create('salary_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('paid_on');
            $table->string('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_payouts');
        Schema::dropIfExists('salary_entries');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['salary_amount', 'salary_type', 'salary_starts_on', 'salary_accrued_until']);
        });
    }
};
