<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Why customers opt out of marketing (Rodeo → Emails → Unsubscribe Reasons). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opt_outs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 30);                     // a key of corral.opt_out_reasons
            $table->string('comment', 500)->nullable();
            $table->string('via', 20);                        // myaccount | corral
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();   // staff who recorded it
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opt_outs');
    }
};
