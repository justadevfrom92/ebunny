<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Call back claims and overdue alerts, staff schedule and shift swaps, save offers, Staff Guide quizzes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('callbacks', function (Blueprint $table) {
            $table->foreignId('claimed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('overdue_alerted_at')->nullable();
        });

        Schema::create('staff_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day')->index();
            $table->string('start_time', 5);                    // "08:00", Central time
            $table->string('end_time', 5);
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('shift_swaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('to_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('asked');     // asked → accepted → approved; or declined / cancelled
            $table->string('note', 300)->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('save_offers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->json('reasons');                            // leave reason keys it fits (config corral.leave_reasons)
            $table->text('script');                             // what staff say
            $table->decimal('credit', 8, 2)->nullable();        // a bill credit that comes with it, if any
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('save_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('save_offer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 30)->nullable();
            $table->string('action', 30);                       // move-out | cancel-order
            $table->string('outcome', 20);                      // saved | declined
            $table->string('note', 300)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guide_article_id')->constrained()->cascadeOnDelete();
            $table->string('question', 300);
            $table->json('choices');
            $table->unsignedTinyInteger('answer');              // index into choices
            $table->timestamps();
        });

        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guide_article_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('score');
            $table->unsignedSmallInteger('total');
            $table->json('answers')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['quiz_attempts', 'quiz_questions', 'save_attempts', 'save_offers', 'shift_swaps', 'staff_shifts'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('callbacks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('claimed_by');
            $table->dropColumn(['claimed_at', 'overdue_alerted_at']);
        });
    }
};
