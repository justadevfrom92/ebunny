<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Texts held for quiet hours (status "held"): sent when the customer's 9 AM comes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_logs', fn (Blueprint $table) => $table->timestamp('send_after')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('contact_logs', fn (Blueprint $table) => $table->dropColumn('send_after'));
    }
};
