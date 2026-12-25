<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** المالك لا يسحب من محل معيّن. السجلات القديمة تحتفظ بمحلها لكنه لم يعد يُستعمل. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('withdrawals', fn (Blueprint $table) => $table->unsignedBigInteger('shop_id')->nullable()->change());
    }

    public function down(): void
    {
        // لا رجوع إلى NOT NULL: قد توجد سحوبات بلا محل
    }
};
