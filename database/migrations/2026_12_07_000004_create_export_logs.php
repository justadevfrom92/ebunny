<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sheriff → Export Log: every file someone downloaded or exported from the admin. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('export_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('impersonator_id')->nullable()->constrained('users')->nullOnDelete();   // using Log in as
            $table->string('file', 255)->nullable();       // the file name they got
            $table->string('type', 60)->nullable();        // csv, xlsx, pdf …
            $table->unsignedBigInteger('bytes')->nullable();
            $table->string('route', 120)->nullable();
            $table->string('url', 500);
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_logs');
    }
};
