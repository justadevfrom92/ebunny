<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Due date reminders, prepaid, payment extensions, paperless sign-ups, bill disputes, disconnect holds. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->unsignedTinyInteger('due_reminder_days')->nullable();   // remind me this many days before my bill is due
            $t->date('due_reminded_for')->nullable();                   // the due date the last reminder was for
            $t->boolean('prepaid')->default(false);
            $t->unsignedTinyInteger('prepaid_alert_days')->nullable();
            $t->timestamp('prepaid_alerted_at')->nullable();
            $t->timestamp('paperless_credited_at')->nullable();
        });
        Schema::create('payment_extensions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('bill_id')->nullable()->constrained()->nullOnDelete();
            $t->date('from_date');
            $t->date('to_date');
            $t->string('source', 20);                                    // My Account | Corral
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('paperless_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->boolean('on');
            $t->decimal('credit', 8, 2)->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('bill_disputes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('bill_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('amount', 10, 2);
            $t->text('reason');
            $t->string('status', 20)->default('open');                  // open | credited | denied
            $t->date('due_by');
            $t->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('resolved_at')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('resolution')->nullable();
            $t->decimal('credit_amount', 10, 2)->nullable();
            $t->timestamp('overdue_noticed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('disconnect_holds', function (Blueprint $t) {
            $t->id();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('reason', 200);
            $t->string('zips', 1000)->nullable();                        // none = everywhere
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disconnect_holds');
        Schema::dropIfExists('bill_disputes');
        Schema::dropIfExists('paperless_changes');
        Schema::dropIfExists('payment_extensions');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['due_reminder_days', 'due_reminded_for', 'prepaid', 'prepaid_alert_days', 'prepaid_alerted_at', 'paperless_credited_at']));
    }
};
