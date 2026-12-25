<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** رمز تحقق فريد لكل فاتورة، يُطبع باركود على نسخة الزبون. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('verify_code', 12)->nullable()->after('number');
        });

        $used = [];
        foreach (DB::table('invoices')->orderBy('id')->pluck('id') as $id) {
            do {
                $code = str_pad((string) random_int(0, 999_999_999_999), 12, '0', STR_PAD_LEFT);
            } while (isset($used[$code]));
            $used[$code] = true;
            DB::table('invoices')->where('id', $id)->update(['verify_code' => $code]);
        }

        Schema::table('invoices', fn (Blueprint $table) => $table->unique('verify_code'));
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['verify_code']);
            $table->dropColumn('verify_code');
        });
    }
};
