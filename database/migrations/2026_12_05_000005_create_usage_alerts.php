<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usage alerts: daily meter readings (from the smart meter, e.g. Smart Meter Texas) and each customer's alert
 * setting (My Account → Profile & Preferences): text or email when this month is on pace to pass their limit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meter_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->date('read_on');
            $table->decimal('kwh', 8, 2);
            $table->unique(['customer_id', 'read_on']);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('usage_alert')->default(false);
            $table->unsignedInteger('usage_alert_kwh')->nullable();      // alert when the month is on pace to pass this
            $table->string('usage_alert_channel', 10)->default('sms');    // sms | email
            $table->date('usage_alerted_on')->nullable();                // last alert (one a month)
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meter_reads');
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['usage_alert', 'usage_alert_kwh', 'usage_alert_channel', 'usage_alerted_on']));
    }
};
