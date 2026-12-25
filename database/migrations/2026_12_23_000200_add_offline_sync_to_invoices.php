<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الفواتير المحفوظة بدون إنترنت.
 *
 * client_uuid: رمز يولّده المتصفح لكل فاتورة جديدة. إذا وصلت نفس الفاتورة مرتين
 * (انقطع الاتصال بعد الحفظ وقبل وصول الرد فأعاد المتصفح الإرسال) تُعاد الفاتورة الموجودة ولا تتكرر.
 *
 * offline_created_at: وقت إدخال الفاتورة على جهاز البائع حين كان بلا إنترنت
 * (فارغ للفواتير العادية). وقت وصولها للخادم هو created_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->unique()->after('number');
            $table->dateTime('offline_created_at')->nullable()->after('created_by');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['client_uuid']);
            $table->dropColumn(['client_uuid', 'offline_created_at']);
        });
    }
};
