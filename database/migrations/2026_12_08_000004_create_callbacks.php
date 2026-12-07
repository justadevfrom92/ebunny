<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Call backs: a customer (My Account) or staff (Corral) picks a time; they show in Corral → Phone Calls → Call Backs. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('callbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 30);
            $table->timestamp('call_at')->index();              // UTC
            $table->string('reason', 60);
            $table->string('details', 500)->nullable();
            $table->string('status', 20)->default('open');      // open, done, no answer, cancelled
            $table->string('via', 20)->default('myaccount');    // myaccount, corral
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();       // staff who booked it
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('done_at')->nullable();
            $table->string('outcome', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('callbacks');
    }
};
