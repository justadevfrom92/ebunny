<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ESIID switch holds, customer meter photos, marketing spend by MSID. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('esiid_holds', function (Blueprint $t) {
            $t->id();
            $t->string('esiid', 40)->index();
            $t->string('reason', 200);
            $t->date('placed_on');
            $t->date('released_on')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('meter_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_file_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('reading');
            $t->date('taken_on');
            $t->string('note', 500)->nullable();
            $t->string('status', 20)->default('new');          // new | matches | re-read | unreadable
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('channel_spend', function (Blueprint $t) {
            $t->id();
            $t->string('msid', 10);
            $t->string('month', 7);   // 2026-11
            $t->decimal('amount', 12, 2);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['msid', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_spend');
        Schema::dropIfExists('meter_photos');
        Schema::dropIfExists('esiid_holds');
    }
};
