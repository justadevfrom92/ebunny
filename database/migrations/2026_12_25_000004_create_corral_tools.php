<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Queue assignment, do-not-call list, past-due notices. (Field-level history comes from history_items, which already records each change.) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_items', function (Blueprint $t) {
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('assigned_at')->nullable();
        });
        Schema::create('do_not_call', function (Blueprint $t) {
            $t->id();
            $t->string('phone', 10)->unique();           // 10 digits
            $t->string('reason', 200)->nullable();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('past_due_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('bill_id')->constrained()->cascadeOnDelete();
            $t->string('step', 30);
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['bill_id', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('past_due_notices');
        Schema::dropIfExists('do_not_call');
        Schema::table('work_items', function (Blueprint $t) {
            $t->dropConstrainedForeignId('assigned_to');
            $t->dropColumn('assigned_at');
        });
    }
};
