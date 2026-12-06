<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Shift handoff (My Work): a note for the next shift in one app, and who has read it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('handoff_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('app', 30);                                   // who sees it: everyone who can open this app
            $table->text('body');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();   // an account it's about
            $table->timestamps();
            $table->index(['app', 'created_at']);
        });
        Schema::create('handoff_reads', function (Blueprint $table) {
            $table->foreignId('handoff_note_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->primary(['handoff_note_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('handoff_reads');
        Schema::dropIfExists('handoff_notes');
    }
};
