<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ticket rating texts and escalation, saved notes, and the staff-written how-to guide. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $t) {
            $t->timestamp('rating_asked_at')->nullable();   // the "how did we do?" text or email went out
            $t->timestamp('escalated_at')->nullable();      // Leads were told nobody had answered in time
        });
        Schema::create('note_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('category', 40)->nullable();
            $t->string('action', 80)->nullable();
            $t->text('body');
            $t->boolean('shared')->default(true);            // everyone sees it, or only the person who wrote it
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('uses')->default(0);
            $t->timestamps();
        });
        Schema::create('guide_articles', function (Blueprint $t) {
            $t->id();
            $t->string('title', 150);
            $t->string('topic', 40);
            $t->text('summary')->nullable();
            $t->json('steps');                                // ordered list of steps
            $t->text('tips')->nullable();
            $t->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('views')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guide_articles');
        Schema::dropIfExists('note_templates');
        Schema::table('support_tickets', fn (Blueprint $t) => $t->dropColumn(['rating_asked_at', 'escalated_at']));
    }
};
