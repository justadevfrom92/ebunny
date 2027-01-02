<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Promo codes for the Shop: a code is used on website sign-ups (a bill credit) or at Shop checkout
 * (dollars or a percent off the items). Shop orders keep the code and how much it took off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $t) {
            $t->string('applies_to', 10)->default('signup');   // signup | shop
            $t->decimal('percent_off', 5, 2)->nullable();       // shop codes: a percent off instead of dollars
        });
        Schema::table('shop_orders', function (Blueprint $t) {
            $t->string('promo_code', 30)->nullable();
            $t->decimal('promo_discount', 10, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('promo_codes', fn (Blueprint $t) => $t->dropColumn(['applies_to', 'percent_off']));
        Schema::table('shop_orders', fn (Blueprint $t) => $t->dropColumn(['promo_code', 'promo_discount']));
    }
};
