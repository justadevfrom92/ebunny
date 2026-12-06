<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Contract renewal reminders sent (60, 30 and 14 days before the contract ends), so each goes once. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('renewal_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_term_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('days_before');   // 60, 30 or 14
            $table->string('sent_by', 20);                  // email, email+text
            $table->timestamp('created_at')->nullable();
            $table->unique(['plan_term_id', 'days_before']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('renewal_reminders');
    }
};
