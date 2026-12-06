<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sheriff → Allowed IPs: while the list has any entries, staff can only sign in to the admin from those addresses
 * (office, VPN), except people allowed to sign in from anywhere.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allowed_ips', function (Blueprint $table) {
            $table->id();
            $table->string('range', 50);          // one address (203.0.113.10) or a range (203.0.113.0/24)
            $table->string('label', 100);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('ip_anywhere')->default(false);         // may sign in from any IP address
            $table->string('ip_anywhere_reason', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('allowed_ips');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['ip_anywhere', 'ip_anywhere_reason']));
    }
};
