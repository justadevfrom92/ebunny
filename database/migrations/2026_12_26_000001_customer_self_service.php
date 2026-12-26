<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Monthly budget alerts, AutoPay nudge, per-topic contact choices, peak day alerts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->decimal('budget_amount', 10, 2)->nullable();       // My Account → Monthly Budget
            $table->date('budget_alerted_for')->nullable();             // the last bill date of the cycle they were told about
            $table->timestamp('autopay_nudged_at')->nullable();
            $table->json('contact_prefs')->nullable();                  // topic => text | email | both
            $table->boolean('peak_alerts')->default(false);             // asked for peak day texts (Peak Perks customers get them anyway)
        });

        Schema::create('peak_days', function (Blueprint $table) {
            $table->id();
            $table->date('day')->index();
            $table->unsignedTinyInteger('start_hour');                  // 0-23, Central time
            $table->unsignedTinyInteger('end_hour');
            $table->string('zips', 500)->nullable();                    // blank = everyone; "77002, 787" like weather notices
            $table->string('note', 300)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('sent_count')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('peak_days');
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['budget_amount', 'budget_alerted_for', 'autopay_nudged_at', 'contact_prefs', 'peak_alerts']));
    }
};
