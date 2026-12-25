<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * عمولة البائع: نسبة مئوية من ربح فواتيره (المبيعات بعد خصم التكلفة) يحددها المدير.
 *
 * النسبة تُنسخ في كل فاتورة لحظة إنشائها، فتغيير نسبة البائع لاحقاً لا يغيّر فواتيره السابقة.
 * الفواتير الموجودة قبل هذه الميزة: نسبة 0 وعمولة 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('commission_rate', 5, 2)->default(0)->after('role');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('commission_rate', 5, 2)->default(0)->after('profit');
            $table->decimal('commission', 12, 2)->default(0)->after('commission_rate');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['commission_rate', 'commission']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('commission_rate');
        });
    }
};
