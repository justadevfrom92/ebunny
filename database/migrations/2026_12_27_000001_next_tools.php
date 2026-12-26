<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Outage texts and all-clears, holiday due-date notices, hardship holds, failed payment follow-up, time off,
 * ticket macros, fee answers, due days per plan and contract letter reminders.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_notices', function (Blueprint $t) {
            $t->boolean('text_customers')->default(false);
            $t->unsignedInteger('texted_count')->nullable();
            $t->timestamp('all_clear_at')->nullable();
            $t->unsignedInteger('all_clear_count')->nullable();
        });
        Schema::table('contact_logs', fn (Blueprint $t) => $t->foreignId('site_notice_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('customers', function (Blueprint $t) {
            $t->date('holiday_notified_for')->nullable();      // the due date the holiday notice was about
            $t->string('hardship_reason', 30)->nullable();      // config billing.hardship.reasons
            $t->date('hardship_until')->nullable();
            $t->string('hardship_note', 300)->nullable();
            $t->foreignId('hardship_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('payments', function (Blueprint $t) {
            $t->timestamp('followed_up_at')->nullable();
            $t->foreignId('followed_up_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('plans', fn (Blueprint $t) => $t->unsignedTinyInteger('due_days')->nullable());   // days from bill date to due date; null = config billing.due_days
        Schema::table('contract_letters', fn (Blueprint $t) => $t->timestamp('reminded_at')->nullable());
        Schema::create('time_off_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('reason', 30);                           // config corral.time_off_reasons
            $t->string('note', 300)->nullable();
            $t->string('status', 20)->default('asked');         // asked | approved | denied | cancelled
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 300)->nullable();
            $t->timestamps();
        });
        Schema::create('ticket_macros', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->text('body');                                   // {first_name} {account} {agent} are filled in
            $t->string('status', 20)->nullable();               // set the ticket to this after replying
            $t->string('topic', 20)->nullable();                // and this topic
            $t->boolean('shared')->default(true);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('uses')->default(0);
            $t->timestamps();
        });
        Schema::create('fee_answers', function (Blueprint $t) {
            $t->id();
            $t->string('fee', 80);                              // matched against the charge's description (starts with)
            $t->text('answer');                                 // what to tell the customer; {amount} {date} are filled in
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_answers');
        Schema::dropIfExists('ticket_macros');
        Schema::dropIfExists('time_off_requests');
        Schema::table('contract_letters', fn (Blueprint $t) => $t->dropColumn('reminded_at'));
        Schema::table('plans', fn (Blueprint $t) => $t->dropColumn('due_days'));
        Schema::table('payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('followed_up_by');
            $t->dropColumn('followed_up_at');
        });
        Schema::table('customers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('hardship_by');
            $t->dropColumn(['holiday_notified_for', 'hardship_reason', 'hardship_until', 'hardship_note']);
        });
        Schema::table('contact_logs', fn (Blueprint $t) => $t->dropConstrainedForeignId('site_notice_id'));
        Schema::table('site_notices', fn (Blueprint $t) => $t->dropColumn(['text_customers', 'texted_count', 'all_clear_at', 'all_clear_count']));
    }
};
