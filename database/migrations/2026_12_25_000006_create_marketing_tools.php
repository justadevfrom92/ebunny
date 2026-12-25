<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Promo code limits, referral credit payouts, customer uploads from My Account and signed contracts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $t) {
            $t->unsignedInteger('max_uses')->nullable();             // empty = no limit
            $t->boolean('new_customers_only')->default(false);       // no earlier account with the same email, phone or ESIID
        });
        Schema::create('referral_payouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('friend_id')->unique()->constrained('customers')->cascadeOnDelete();
            $t->foreignId('referrer_id')->nullable()->constrained('customers')->nullOnDelete();
            $t->decimal('amount', 8, 2);                              // each, to the friend and to the referrer
            $t->timestamp('created_at');
        });
        Schema::table('customer_files', function (Blueprint $t) {
            $t->string('uploaded_by')->nullable();                   // Customer (My Account) or a staff name
            $t->string('upload_type')->nullable();                   // what the customer said it is
        });
        Schema::table('plan_terms', function (Blueprint $t) {
            $t->timestamp('signed_at')->nullable();
            $t->string('signed_name')->nullable();
            $t->string('signed_ip', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('plan_terms', fn (Blueprint $t) => $t->dropColumn(['signed_at', 'signed_name', 'signed_ip']));
        Schema::table('customer_files', fn (Blueprint $t) => $t->dropColumn(['uploaded_by', 'upload_type']));
        Schema::dropIfExists('referral_payouts');
        Schema::table('promo_codes', fn (Blueprint $t) => $t->dropColumn(['max_uses', 'new_customers_only']));
    }
};
