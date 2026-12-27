<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rate change notices: one per customer per upcoming rate
        Schema::create('rate_change_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('rate_id')->constrained()->cascadeOnDelete();
            $t->decimal('old_energy', 8, 4)->nullable();
            $t->decimal('new_energy', 8, 4);
            $t->date('effective_on');
            $t->string('channel', 20)->nullable();   // SMS, Email, or null when neither could be sent
            $t->timestamp('created_at')->nullable();
            $t->unique(['customer_id', 'rate_id']);
        });

        // Payments that came in without a matching account (Caboose → Unmatched Payments)
        Schema::create('unmatched_payments', function (Blueprint $t) {
            $t->id();
            $t->date('received_on');
            $t->decimal('amount', 10, 2);
            $t->string('method', 40);
            $t->string('reference', 80)->nullable();
            $t->string('payer', 120)->nullable();
            $t->string('note', 300)->nullable();
            $t->string('status', 20)->default('open');   // open | applied | returned
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
        });

        // Deposit interest per account per year (Caboose → Deposit Interest)
        Schema::create('deposit_interest', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('year');
            $t->decimal('deposit', 10, 2);
            $t->decimal('rate', 6, 3);
            $t->unsignedSmallInteger('days');
            $t->decimal('amount', 10, 2);
            $t->timestamp('credited_at')->nullable();
            $t->foreignId('credited_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['customer_id', 'year']);
        });

        Schema::table('customers', function (Blueprint $t) {
            $t->date('credit_since')->nullable();             // first day the balance went below zero
            $t->timestamp('credit_offer_sent_at')->nullable();
            $t->timestamp('email_bounced_at')->nullable();      // ask for a new email in My Account
            $t->timestamp('phone_bad_at')->nullable();          // ask for a new phone in My Account
            $t->string('phone_bad_reason', 60)->nullable();
            $t->timestamp('records_hold_at')->nullable();       // records hold: nothing on the account is cleaned up or deleted
            $t->foreignId('records_hold_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('records_hold_reason', 300)->nullable();
            $t->timestamp('anonymized_at')->nullable();         // closed account cleanup
        });

        // Outage tickets tagged with the outage banner covering the customer's ZIP
        Schema::table('support_tickets', fn (Blueprint $t) => $t->foreignId('site_notice_id')->nullable()->constrained('site_notices')->nullOnDelete());

        // Read-only roles (Auditor): can open every page their apps allow, but can't save anything
        Schema::table('roles', fn (Blueprint $t) => $t->boolean('read_only')->default(false));

        // A reason given to open a flagged account
        Schema::table('account_views', fn (Blueprint $t) => $t->string('reason', 300)->nullable());

        // Showing hidden details (SSN last 4) on an account
        Schema::create('sensitive_reveals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('field', 40);
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->nullable();
        });

        // Caller check: what staff confirmed with the caller before changing the account
        Schema::create('caller_checks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('caller', 120)->nullable();             // who called, when not the account holder
            $t->json('checks');
            $t->timestamp('created_at')->nullable();
            $t->index(['customer_id', 'user_id', 'created_at']);
        });

        // Slow pages (Sheriff → Slow Pages)
        Schema::create('slow_requests', function (Blueprint $t) {
            $t->id();
            $t->string('route', 120)->nullable();
            $t->string('method', 8);
            $t->string('path', 300);
            $t->unsignedInteger('ms');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->index(['route', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slow_requests');
        Schema::dropIfExists('caller_checks');
        Schema::dropIfExists('sensitive_reveals');
        Schema::table('account_views', fn (Blueprint $t) => $t->dropColumn('reason'));
        Schema::table('roles', fn (Blueprint $t) => $t->dropColumn('read_only'));
        Schema::table('support_tickets', fn (Blueprint $t) => $t->dropConstrainedForeignId('site_notice_id'));
        Schema::table('customers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('records_hold_by');
            $t->dropColumn(['credit_since', 'credit_offer_sent_at', 'email_bounced_at', 'phone_bad_at', 'phone_bad_reason', 'records_hold_at', 'records_hold_reason', 'anonymized_at']);
        });
        Schema::dropIfExists('deposit_interest');
        Schema::dropIfExists('unmatched_payments');
        Schema::dropIfExists('rate_change_notices');
    }
};
