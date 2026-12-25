<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ticket auto-assign topics, new-hire training checklist, call quality reviews. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ranger_agents', function (Blueprint $t) {
            $t->json('topics')->nullable();   // ticket topics they take when auto-assigning; null = all
        });
        Schema::table('support_tickets', function (Blueprint $t) {
            $t->timestamp('auto_assigned_at')->nullable();
            $t->timestamp('auto_closed_at')->nullable();
        });
        Schema::create('training_items', function (Blueprint $t) {
            $t->id();
            $t->string('title', 150);
            $t->text('details')->nullable();
            $t->foreignId('guide_article_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('training_progress', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('training_item_id')->constrained()->cascadeOnDelete();
            $t->timestamp('done_at')->nullable();
            $t->timestamp('signed_off_at')->nullable();
            $t->foreignId('signed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unique(['user_id', 'training_item_id']);
        });
        Schema::create('call_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('phonecall_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();      // who took the call
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->json('scores');
            $t->decimal('percent', 5, 1);
            $t->text('comment')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_reviews');
        Schema::dropIfExists('training_progress');
        Schema::dropIfExists('training_items');
        Schema::table('support_tickets', fn (Blueprint $t) => $t->dropColumn(['auto_assigned_at', 'auto_closed_at']));
        Schema::table('ranger_agents', fn (Blueprint $t) => $t->dropColumn('topics'));
    }
};
