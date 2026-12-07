<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Unfinished sign-ups: when we emailed them a link to finish. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signups', function (Blueprint $table) {
            $table->timestamp('followed_up_at')->nullable();
            $table->foreignId('follow_up_log_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('signups', fn (Blueprint $table) => $table->dropColumn(['followed_up_at', 'follow_up_log_id']));
    }
};
