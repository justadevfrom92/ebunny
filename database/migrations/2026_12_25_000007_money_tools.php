<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-role credit limits, self-service payment arrangements, write-offs and collections. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', fn (Blueprint $t) => $t->decimal('credit_limit', 10, 2)->nullable());   // credits over this go to a Lead; empty = the default
        Schema::table('payment_plans', fn (Blueprint $t) => $t->string('source', 30)->nullable());       // My Account when the customer set it up
        Schema::table('customers', function (Blueprint $t) {
            $t->timestamp('written_off_at')->nullable();
            $t->decimal('written_off_amount', 10, 2)->nullable();
            $t->timestamp('collections_at')->nullable();             // sent to a collection agency
            $t->decimal('collections_amount', 10, 2)->nullable();
            $t->foreignId('collections_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('collections_exported_at')->nullable();    // in a collections file
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('collections_by');
            $t->dropColumn(['written_off_at', 'written_off_amount', 'collections_at', 'collections_amount', 'collections_exported_at']);
        });
        Schema::table('payment_plans', fn (Blueprint $t) => $t->dropColumn('source'));
        Schema::table('roles', fn (Blueprint $t) => $t->dropColumn('credit_limit'));
    }
};
