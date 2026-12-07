<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A customer's own window for routine texts (hours, their time); null = the usual 9 AM - 8 PM. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedTinyInteger('text_start_hour')->nullable();
            $table->unsignedTinyInteger('text_end_hour')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['text_start_hour', 'text_end_hour']));
    }
};
