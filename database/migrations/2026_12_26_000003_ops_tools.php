<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bill delivery (which email carried which bill) and bill messages for chosen ZIPs or plans. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_logs', function (Blueprint $t) {
            $t->foreignId('bill_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
            $t->string('to_address', 191)->nullable();      // the email address or phone it went to
        });
        Schema::create('bill_messages', function (Blueprint $t) {
            $t->id();
            $t->string('title', 80);
            $t->string('body', 120);                        // one line on the bill PDF; also shown in My Account → Bills
            $t->date('starts_on');
            $t->date('ends_on');
            $t->json('zips')->nullable();                   // null = every ZIP
            $t->json('plan_ids')->nullable();               // null = every plan
            $t->boolean('active')->default(true);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_messages');
        Schema::table('contact_logs', function (Blueprint $t) {
            $t->dropConstrainedForeignId('bill_id');
            $t->dropColumn('to_address');
        });
    }
};
