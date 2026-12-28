<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rejected orders with reason and fix, skip AutoPay once, delivery charge notices, export approval,
 * campaign landing pages, sign-up steps, feature switches, estate accounts, bill checks, staff languages,
 * call review scoring checks and email confirmation before paperless.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_rejections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->string('reason', 60);
            $t->string('note', 500)->nullable();
            $t->string('status', 20)->default('open');          // open | resent | cancelled
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
            $t->index(['customer_id', 'status']);
        });

        Schema::table('customers', function (Blueprint $t) {
            $t->date('autopay_skip_due')->nullable();            // AutoPay skipped for the bill due this day
            $t->timestamp('paperless_pending_at')->nullable();   // asked for paperless; waiting for the email link
            $t->string('paperless_pending_email', 200)->nullable();
        });

        Schema::create('delivery_charge_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tdsp_fee_id')->constrained()->cascadeOnDelete();
            $t->decimal('old_per_kwh', 8, 4)->nullable();
            $t->decimal('new_per_kwh', 8, 4);
            $t->decimal('old_per_bill', 8, 2)->nullable();
            $t->decimal('new_per_bill', 8, 2);
            $t->date('effective_on');
            $t->string('channel', 10)->nullable();
            $t->timestamp('created_at');
            $t->unique(['customer_id', 'tdsp_fee_id']);
        });

        Schema::table('report_runs', function (Blueprint $t) {
            $t->string('approval', 20)->nullable();              // null (not needed) | waiting | approved | denied
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->string('approval_note', 300)->nullable();
        });

        Schema::create('campaign_landings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $t->string('slug', 60)->unique();
            $t->string('title', 120);
            $t->string('headline', 160);
            $t->text('body')->nullable();
            $t->string('button_text', 40)->default('See Plans');
            $t->string('msid', 20)->nullable();                  // sign-ups from the page carry this MSID
            $t->string('promo_code', 40)->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedInteger('visits')->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('signup_steps', function (Blueprint $t) {
            $t->id();
            $t->string('visit', 64);                             // hash of the browser session, nothing personal
            $t->string('step', 20);                              // started | address | plan | about | done
            $t->string('msid', 20)->nullable();
            $t->timestamp('created_at')->index();
            $t->unique(['visit', 'step']);
        });

        Schema::create('feature_switches', function (Blueprint $t) {
            $t->id();
            $t->string('key', 60)->unique();
            $t->boolean('on')->default(true);
            $t->string('note', 200)->nullable();
            $t->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('customer_estates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->unique()->constrained()->cascadeOnDelete();
            $t->date('passed_on')->nullable();
            $t->string('contact_name', 150);
            $t->string('relation', 60)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('email', 200)->nullable();
            $t->string('mail_to', 300)->nullable();              // where the final bill and letters go
            $t->string('note', 1000)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('bill_checks', function (Blueprint $t) {
            $t->id();
            $t->date('billed_on')->unique();                     // the bill run: every bill dated this day
            $t->string('status', 20)->default('checking');       // checking | released | held
            $t->json('sample');                                  // bill ids picked to look over
            $t->json('marks')->nullable();                       // {bill_id: {ok: bool, note, by, at}}
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('note', 500)->nullable();
            $t->timestamps();
        });
        Schema::table('bills', fn (Blueprint $t) => $t->timestamp('held_at')->nullable());

        Schema::table('users', fn (Blueprint $t) => $t->json('languages')->nullable());

        Schema::create('call_calibrations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('phonecall_id')->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 20)->default('open');           // open | closed
            $t->string('note', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('call_calibration_scores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('call_calibration_id')->constrained()->cascadeOnDelete();
            $t->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete();
            $t->json('scores');
            $t->decimal('percent', 5, 1);
            $t->string('comment', 1000)->nullable();
            $t->timestamps();
            $t->unique(['call_calibration_id', 'reviewer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_calibration_scores');
        Schema::dropIfExists('call_calibrations');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('languages'));
        Schema::table('bills', fn (Blueprint $t) => $t->dropColumn('held_at'));
        Schema::dropIfExists('bill_checks');
        Schema::dropIfExists('customer_estates');
        Schema::dropIfExists('feature_switches');
        Schema::dropIfExists('signup_steps');
        Schema::dropIfExists('campaign_landings');
        Schema::table('report_runs', function (Blueprint $t) {
            $t->dropConstrainedForeignId('approved_by');
            $t->dropColumn(['approval', 'approved_at', 'approval_note']);
        });
        Schema::dropIfExists('delivery_charge_notices');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['autopay_skip_due', 'paperless_pending_at', 'paperless_pending_email']));
        Schema::dropIfExists('order_rejections');
    }
};
