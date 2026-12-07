<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Win-back emails: an offer to former customers a set number of days after they leave (Rodeo → Win-Back Emails). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('win_back_offers', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('days')->unique();     // days after they left
            $table->boolean('active')->default(false);
            $table->string('offer', 500);                       // goes into the email as {{offer}}
            $table->string('promo_code', 40)->nullable();       // goes in as {{promo_code}}
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('win_back_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('days');
            $table->string('offer', 500);
            $table->string('promo_code', 40)->nullable();
            $table->foreignId('contact_log_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable()->index();
            $table->unique(['customer_id', 'days']);
        });
        // The two emails, off until someone writes the offer and turns them on in Rodeo
        foreach ([60, 90] as $days) {
            DB::table('win_back_offers')->insert(['days' => $days, 'active' => false, 'offer' => 'Your offer goes here.', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('win_back_sends');
        Schema::dropIfExists('win_back_offers');
    }
};
