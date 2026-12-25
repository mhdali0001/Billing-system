<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تقسيط الفواتير: خطة أقساط على الفاتورة، والمبالغ المحصّلة من الزبون.
 * الفواتير السابقة نقدية ومدفوعة بالكامل.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('payment_type', 12)->default('cash')->after('commission');
            $table->unsignedSmallInteger('installments_count')->nullable()->after('payment_type');
            $table->string('installment_frequency', 10)->nullable()->after('installments_count');
            $table->date('first_due_date')->nullable()->after('installment_frequency');
            // محفوظان للبحث والفرز: مجموع ما دفعه الزبون، وتاريخ أقدم قسط غير مسدد
            $table->decimal('paid', 12, 2)->default(0)->after('first_due_date');
            $table->date('next_due_date')->nullable()->after('paid');

            $table->index(['payment_type', 'status', 'next_due_date']);
        });

        DB::table('invoices')->update(['paid' => DB::raw('total')]);

        Schema::create('installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->date('due_date');
            $table->decimal('amount', 12, 2);

            $table->unique(['invoice_id', 'sequence']);
        });

        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('paid_on');
            $table->boolean('is_down_payment')->default(false);
            $table->string('note')->nullable();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payments');
        Schema::dropIfExists('installments');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['payment_type', 'status', 'next_due_date']);
            $table->dropColumn(['payment_type', 'installments_count', 'installment_frequency', 'first_due_date', 'paid', 'next_due_date']);
        });
    }
};
