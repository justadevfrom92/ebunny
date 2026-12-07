<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pick your due date (bill_due_day) and Balanced Billing (the steady monthly amount, set when they join). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedTinyInteger('bill_due_day')->nullable();            // 1 – 28; null = the usual date
            $table->decimal('balanced_amount', 10, 2)->nullable();
            $table->date('balanced_since')->nullable();
            $table->unsignedBigInteger('autopay_notice_payment_id')->nullable();   // the failed AutoPay we last told them about
        });
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['bill_due_day', 'balanced_amount', 'balanced_since', 'autopay_notice_payment_id']));
    }
};
