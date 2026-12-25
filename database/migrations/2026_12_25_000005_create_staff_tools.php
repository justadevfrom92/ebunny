<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Notification quiet hours, scheduled exports, shared sign-in alerts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->unsignedTinyInteger('quiet_start')->nullable();   // hour, Central time; null = no quiet hours
            $t->unsignedTinyInteger('quiet_end')->nullable();
        });
        Schema::create('export_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('source', 10);                              // search | report
            $t->foreignId('saved_search_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('saved_report_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('frequency', 10);                           // daily | weekly | monthly
            $t->unsignedTinyInteger('weekday')->nullable();        // 1 Monday … 7 Sunday
            $t->unsignedTinyInteger('month_day')->nullable();      // 1–28
            $t->unsignedTinyInteger('hour')->default(7);           // Central time
            $t->string('email', 200);
            $t->boolean('active')->default(true);
            $t->timestamp('last_sent_at')->nullable();
            $t->unsignedInteger('last_rows')->nullable();
            $t->timestamps();
        });
        Schema::create('shared_login_alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->json('places');                                    // [{ip, user_agent, last_active}]
            $t->timestamp('created_at')->useCurrent();
            $t->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_login_alerts');
        Schema::dropIfExists('export_schedules');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['quiet_start', 'quiet_end']));
    }
};
