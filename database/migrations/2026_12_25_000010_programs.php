<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Closing checklist, low-income discount, critical care expiry, contract end letters, partner commissions. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->date('closed_on')->nullable();              // the day the account's status became a leaving one
            $t->json('closing_checks')->nullable();         // checklist items marked done by hand: key => [by, at]
            $t->date('low_income_certified_on')->nullable();
            $t->date('low_income_expires_on')->nullable();
            $t->date('low_income_reminded_on')->nullable();
        });
        Schema::table('customer_flags', function (Blueprint $t) {
            $t->date('expires_on')->nullable();             // e.g. a critical care certification's end date
            $t->date('reminded_on')->nullable();
            $t->timestamp('expiry_noticed_at')->nullable();
        });
        Schema::create('contract_letters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_term_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->timestamp('printed_at')->nullable();
            $t->foreignId('printed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('mailed_at')->nullable();
            $t->foreignId('mailed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique('plan_term_id');
        });
        Schema::create('commission_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('crm_partner_id')->constrained()->cascadeOnDelete();
            $t->string('month', 7);                          // 2026-11
            $t->unsignedInteger('accounts');
            $t->unsignedInteger('kwh');
            $t->decimal('revenue', 12, 2);
            $t->decimal('amount', 10, 2);
            $t->string('reference', 60)->nullable();
            $t->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['crm_partner_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_payments');
        Schema::dropIfExists('contract_letters');
        Schema::table('customer_flags', fn (Blueprint $t) => $t->dropColumn(['expires_on', 'reminded_on', 'expiry_noticed_at']));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['closed_on', 'closing_checks', 'low_income_certified_on', 'low_income_expires_on', 'low_income_reminded_on']));
    }
};
