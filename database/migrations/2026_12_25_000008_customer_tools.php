<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** High-usage day alerts, and each My Account sign-in (device) so customers can see them and sign others out. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->boolean('spike_alert')->default(false);     // tell me about a day far above my usual
            $t->date('spike_alerted_on')->nullable();
        });
        Schema::create('customer_sign_ins', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->string('session_id', 100)->index();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 300)->nullable();
            $t->timestamp('created_at');
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('signed_out_at')->nullable();
            $t->string('signed_out_by', 30)->nullable();    // themselves | another device
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_sign_ins');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['spike_alert', 'spike_alerted_on']));
    }
};
