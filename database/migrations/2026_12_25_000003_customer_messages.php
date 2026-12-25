<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Payment receipt texts, move date reminders, expiring AutoPay card reminders, Spanish versions of messages (customers.language already holds English or Spanish). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', fn (Blueprint $t) => $t->timestamp('receipt_sent_at')->nullable());
        Schema::table('service_addresses', function (Blueprint $t) {
            $t->timestamp('start_reminded_at')->nullable();
            $t->timestamp('end_reminded_at')->nullable();
        });
        Schema::table('payment_methods', fn (Blueprint $t) => $t->string('expiry_notice_for', 7)->nullable());   // the expiry date we already reminded about
        Schema::table('email_templates', function (Blueprint $t) {
            $t->string('subject_es', 150)->nullable();
            $t->longText('body_es')->nullable();
        });
        Schema::table('sms_replies', fn (Blueprint $t) => $t->string('body_es', 480)->nullable());
        Schema::table('win_back_offers', fn (Blueprint $t) => $t->string('offer_es', 500)->nullable());
        Schema::table('weather_notices', function (Blueprint $t) {
            $t->string('subject_es', 150)->nullable();
            $t->string('message_es', 640)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('weather_notices', fn (Blueprint $t) => $t->dropColumn(['subject_es', 'message_es']));
        Schema::table('win_back_offers', fn (Blueprint $t) => $t->dropColumn('offer_es'));
        Schema::table('sms_replies', fn (Blueprint $t) => $t->dropColumn('body_es'));
        Schema::table('email_templates', fn (Blueprint $t) => $t->dropColumn(['subject_es', 'body_es']));
        Schema::table('payment_methods', fn (Blueprint $t) => $t->dropColumn('expiry_notice_for'));
        Schema::table('service_addresses', fn (Blueprint $t) => $t->dropColumn(['start_reminded_at', 'end_reminded_at']));
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('receipt_sent_at'));
    }
};
