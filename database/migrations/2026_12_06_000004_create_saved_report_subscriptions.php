<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Walker → Saved Reports: people subscribed to a shared saved report get a copy in My Files each time it runs. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_report_subscriptions', function (Blueprint $table) {
            $table->foreignId('saved_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['saved_report_id', 'user_id']);
        });
        Schema::table('report_runs', fn (Blueprint $table) => $table->foreignId('copied_from_id')->nullable());   // a subscriber's copy of this run
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_report_subscriptions');
        Schema::table('report_runs', fn (Blueprint $table) => $table->dropColumn('copied_from_id'));
    }
};
