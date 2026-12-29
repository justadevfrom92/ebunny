<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Credit check outcome (the SSN itself is never kept), due date change counts, picture descriptions,
 * My Account sign-in lockout, preferred name, weekly usage email, ticket tags and auto-tag rules,
 * bad-rating follow-ups, missed calls, on-call rotation, website link checks, scheduled page publishing,
 * help article reviews and monthly help article gaps, promo end warnings, policy updates.
 * Driver license numbers and states are wiped from the original-system records.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->string('credit_check', 20)->nullable();
            $t->timestamp('credit_checked_at')->nullable();
            $t->unsignedTinyInteger('failed_logins')->default(0);
            $t->timestamp('login_locked_at')->nullable();
            $t->string('preferred_name', 60)->nullable();
            $t->boolean('weekly_usage_email')->default(false);
            $t->timestamp('weekly_usage_sent_at')->nullable();
        });
        Schema::create('due_day_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->index();
            $t->unsignedTinyInteger('from_day')->nullable();
            $t->unsignedTinyInteger('to_day');
            $t->string('changed_by', 100);
            $t->timestamp('created_at')->nullable();
        });
        Schema::table('customer_files', fn (Blueprint $t) => $t->string('description', 300)->nullable());
        Schema::table('support_ticket_attachments', fn (Blueprint $t) => $t->string('description', 300)->nullable());
        Schema::table('support_tickets', fn (Blueprint $t) => $t->json('tags')->nullable());
        Schema::create('ticket_tag_rules', function (Blueprint $t) {
            $t->id();
            $t->string('keyword', 80);
            $t->string('tag', 40);
            $t->boolean('active')->default(true);
            $t->foreignId('created_by')->nullable();
            $t->timestamps();
        });
        Schema::create('rating_followups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('support_ticket_id')->unique();
            $t->string('status', 10)->default('open');   // open, done
            $t->foreignId('user_id')->nullable();         // the Lead who followed up
            $t->string('outcome', 40)->nullable();
            $t->text('note')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
        });
        Schema::table('phonecalls', fn (Blueprint $t) => $t->foreignId('callback_id')->nullable());
        // Missed calls from numbers on no account still get a call back
        Schema::table('callbacks', fn (Blueprint $t) => $t->unsignedBigInteger('customer_id')->nullable()->change());
        Schema::create('on_call_shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id');
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('note', 200)->nullable();
            $t->foreignId('created_by')->nullable();
            $t->timestamps();
        });
        Schema::create('link_checks', function (Blueprint $t) {
            $t->id();
            $t->string('url', 500);
            $t->string('found_on', 300);
            $t->unsignedSmallInteger('status')->nullable();
            $t->string('error', 200)->nullable();
            $t->timestamp('checked_at');
        });
        Schema::table('pages', function (Blueprint $t) {
            $t->timestamp('reviewed_at')->nullable();
            $t->foreignId('reviewed_by')->nullable();
            $t->timestamp('publish_at')->nullable();
            $t->foreignId('publish_by')->nullable();
        });
        Schema::create('help_gap_runs', function (Blueprint $t) {
            $t->id();
            $t->date('month')->unique();
            $t->unsignedInteger('tickets');
            $t->unsignedInteger('calls');
            $t->timestamp('ran_at');
        });
        Schema::create('help_gap_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('help_gap_run_id')->index();
            $t->string('issue', 120);
            $t->unsignedInteger('tickets')->default(0);
            $t->unsignedInteger('calls')->default(0);
            $t->json('examples')->nullable();
            $t->foreignId('closest_page_id')->nullable();
            $t->string('status', 12)->default('open');   // open, covered, drafted, dismissed
            $t->foreignId('page_id')->nullable();         // the draft article started from it
            $t->foreignId('handled_by')->nullable();
            $t->timestamps();
        });
        Schema::table('promo_codes', fn (Blueprint $t) => $t->timestamp('end_warned_at')->nullable());
        Schema::create('policy_updates', function (Blueprint $t) {
            $t->id();
            $t->string('title', 150);
            $t->text('body');
            $t->json('roles')->nullable();   // null = everyone
            $t->foreignId('created_by')->nullable();
            $t->timestamps();
        });
        Schema::create('policy_reads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('policy_update_id');
            $t->foreignId('user_id');
            $t->timestamp('read_at');
            $t->unique(['policy_update_id', 'user_id']);
        });

        // No driver license numbers or states anywhere
        $drop = ['dl_number', 'dl_state'];
        if (Schema::hasTable('data_items')) {
            DB::table('data_items')->where('data', 'like', '%"dl_%')->orderBy('id')->chunkById(500, function ($rows) use ($drop) {
                foreach ($rows as $r) {
                    $d = json_decode($r->data, true);
                    if (is_array($d) && array_intersect(array_keys($d), $drop)) {
                        DB::table('data_items')->where('id', $r->id)->update(['data' => json_encode(array_diff_key($d, array_flip($drop)))]);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['policy_reads', 'policy_updates', 'help_gap_items', 'help_gap_runs', 'link_checks', 'on_call_shifts', 'rating_followups', 'ticket_tag_rules', 'due_day_changes'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('promo_codes', fn (Blueprint $t) => $t->dropColumn('end_warned_at'));
        Schema::table('pages', fn (Blueprint $t) => $t->dropColumn(['reviewed_at', 'reviewed_by', 'publish_at', 'publish_by']));
        Schema::table('phonecalls', fn (Blueprint $t) => $t->dropColumn('callback_id'));
        Schema::table('support_tickets', fn (Blueprint $t) => $t->dropColumn('tags'));
        Schema::table('support_ticket_attachments', fn (Blueprint $t) => $t->dropColumn('description'));
        Schema::table('customer_files', fn (Blueprint $t) => $t->dropColumn('description'));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['credit_check', 'credit_checked_at', 'failed_logins', 'login_locked_at', 'preferred_name', 'weekly_usage_email', 'weekly_usage_sent_at']));
    }
};
