<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Outage Banner: the ZIP codes it's about (for the website's ZIP outage lookup); empty = everywhere. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_notices', fn (Blueprint $table) => $table->string('zips', 1000)->nullable());
    }

    public function down(): void
    {
        Schema::table('site_notices', fn (Blueprint $table) => $table->dropColumn('zips'));
    }
};
