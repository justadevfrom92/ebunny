<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Why customers leave: asked at Disconnect in Corral and on Move Out in My Account (Rodeo → Leaving Reasons). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_reasons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 40)->index();
            $table->string('comment', 500)->nullable();
            $table->string('via', 20);                          // corral, myaccount
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_reasons');
    }
};
