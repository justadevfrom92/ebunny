<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Rodeo → Weather Notices: heat, freeze or storm heads-ups to customers in chosen ZIP codes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weather_notices', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);                         // heat, freeze, storm
            $table->text('zips');
            $table->string('channel', 10);                      // SMS, Email, Both
            $table->string('subject', 150)->nullable();
            $table->text('message');
            $table->unsignedInteger('customers')->default(0);
            $table->unsignedInteger('texts')->default(0);
            $table->unsignedInteger('emails')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weather_notices');
    }
};
