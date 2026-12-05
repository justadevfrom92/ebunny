<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lando → Outage Banner: a notice across the top of every website and My Account page (one on at a time). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_notices', function (Blueprint $table) {
            $table->id();
            $table->string('tone', 20)->default('outage');     // outage (red) | info (blue)
            $table->string('title', 120);
            $table->string('message', 500);
            $table->string('link_label', 60)->nullable();
            $table->string('link_url', 300)->nullable();
            $table->timestamp('ends_at')->nullable();           // turns itself off then
            $table->timestamp('ended_at')->nullable();          // turned off (by hand or at ends_at)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_notices');
    }
};
