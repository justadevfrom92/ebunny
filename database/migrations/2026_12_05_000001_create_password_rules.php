<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Password rules for employees: when each password was set (they expire), and the last few so they can't be reused. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('password_changed_at')->nullable();   // null = must set a new one at next sign-in
        });
        DB::table('users')->update(['password_changed_at' => now()]);   // nobody is forced to change on the day this goes in
        Schema::create('password_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('password');                               // the hash, never the password
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'id']);
        });
        // Each employee's current password counts as their most recent one
        foreach (DB::table('users')->select('id', 'password')->get() as $u) {
            DB::table('password_histories')->insert(['user_id' => $u->id, 'password' => $u->password, 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('password_histories');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('password_changed_at'));
    }
};
