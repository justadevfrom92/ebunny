<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Urgent texts go out at any hour (outage, emergency …); routine ones wait for 9 AM - 8 PM the customer's time. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_logs', fn (Blueprint $table) => $table->string('urgency', 30)->nullable());   // null = routine, else a key of corral.text_hours.urgent
        Schema::table('campaigns', fn (Blueprint $table) => $table->string('urgency', 30)->nullable());
    }

    public function down(): void
    {
        Schema::table('contact_logs', fn (Blueprint $table) => $table->dropColumn('urgency'));
        Schema::table('campaigns', fn (Blueprint $table) => $table->dropColumn('urgency'));
    }
};
