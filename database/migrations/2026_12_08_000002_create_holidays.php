<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sheriff → Holidays: days routine texts wait and bill due dates move to the next business day. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 80);
            $table->boolean('hold_texts')->default(true);      // routine texts wait for the next day
            $table->boolean('move_due_dates')->default(true);  // a bill due that day is due the next business day
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};
