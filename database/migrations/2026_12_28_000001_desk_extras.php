<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Watched accounts, coaching notes, new hire checklist, help article ratings, AutoPay days before the due date,
 * ticket read receipts, Spanish macros, staff linked to their own customer account, and coworker account views.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_watches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->unique(['user_id', 'customer_id']);
        });
        Schema::create('coaching_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();        // the staff member it's about
            $t->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('kind', 20);                                            // praise | coaching | follow_up
            $t->text('body');
            $t->date('follow_up_on')->nullable();
            $t->timestamps();
        });
        Schema::create('onboarding_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('step', 40);
            $t->timestamp('done_at')->nullable();
            $t->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unique(['user_id', 'step']);
        });
        Schema::create('page_ratings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('page_id')->constrained()->cascadeOnDelete();
            $t->boolean('helpful');
            $t->string('comment', 300)->nullable();
            $t->string('visitor', 64)->index();                                // hashed IP + browser, to count one vote each
            $t->timestamp('created_at')->nullable();
        });
        Schema::table('customers', fn (Blueprint $t) => $t->unsignedTinyInteger('autopay_days_before')->nullable());
        Schema::table('support_ticket_messages', function (Blueprint $t) {
            $t->timestamp('read_at')->nullable();
            $t->foreignId('read_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('ticket_macros', fn (Blueprint $t) => $t->text('body_es')->nullable());
        Schema::table('users', fn (Blueprint $t) => $t->string('customer_account', 20)->nullable());
        Schema::table('account_views', fn (Blueprint $t) => $t->foreignId('coworker_id')->nullable()->constrained('users')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('account_views', fn (Blueprint $t) => $t->dropConstrainedForeignId('coworker_id'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('customer_account'));
        Schema::table('ticket_macros', fn (Blueprint $t) => $t->dropColumn('body_es'));
        Schema::table('support_ticket_messages', function (Blueprint $t) {
            $t->dropConstrainedForeignId('read_by');
            $t->dropColumn('read_at');
        });
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('autopay_days_before'));
        Schema::dropIfExists('page_ratings');
        Schema::dropIfExists('onboarding_steps');
        Schema::dropIfExists('coaching_notes');
        Schema::dropIfExists('account_watches');
    }
};
