<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shop: carts kept on the account (with saved-for-later items and the one reminder email), bundles with a
 * price break, a per-account limit on each product, discount and shipping dates on orders (unshipped alert,
 * "did it arrive?" email). Staff: who last edited a website page, the "was this fixed?" text after a
 * call back, and a Lead's lock on a ticket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_carts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->unique();
            $t->json('items')->nullable();
            $t->json('saved')->nullable();
            $t->foreignId('filled_by')->nullable();   // staff who filled it from Corral and texted the link
            $t->timestamp('reminded_at')->nullable();
            $t->timestamps();
        });
        Schema::create('shop_bundles', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->json('skus');
            $t->decimal('savings', 8, 2);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::table('shop_products', function (Blueprint $t) {
            $t->unsignedSmallInteger('limit_per_account')->nullable();
        });
        Schema::table('shop_orders', function (Blueprint $t) {
            $t->decimal('discount', 10, 2)->default(0);
            $t->json('bundles')->nullable();
            $t->timestamp('shipped_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('unshipped_alerted_at')->nullable();
            $t->string('arrival_token', 40)->nullable()->unique();
            $t->timestamp('arrival_asked_at')->nullable();
            $t->string('arrival_answer', 10)->nullable();
            $t->timestamp('arrival_answered_at')->nullable();
        });
        Schema::table('pages', function (Blueprint $t) {
            $t->foreignId('updated_by')->nullable();
        });
        Schema::table('callbacks', function (Blueprint $t) {
            $t->string('fixed_token', 40)->nullable()->unique();
            $t->timestamp('fixed_asked_at')->nullable();
            $t->string('fixed_answer', 10)->nullable();
            $t->timestamp('fixed_answered_at')->nullable();
        });
        Schema::table('support_tickets', function (Blueprint $t) {
            $t->foreignId('locked_by')->nullable();
            $t->timestamp('locked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_carts');
        Schema::dropIfExists('shop_bundles');
        Schema::table('shop_products', fn (Blueprint $t) => $t->dropColumn('limit_per_account'));
        Schema::table('shop_orders', function (Blueprint $t) {
            $t->dropUnique(['arrival_token']);
            $t->dropColumn(['discount', 'bundles', 'shipped_at', 'delivered_at', 'unshipped_alerted_at', 'arrival_token', 'arrival_asked_at', 'arrival_answer', 'arrival_answered_at']);
        });
        Schema::table('pages', fn (Blueprint $t) => $t->dropColumn('updated_by'));
        Schema::table('callbacks', function (Blueprint $t) {
            $t->dropUnique(['fixed_token']);
            $t->dropColumn(['fixed_token', 'fixed_asked_at', 'fixed_answer', 'fixed_answered_at']);
        });
        Schema::table('support_tickets', fn (Blueprint $t) => $t->dropColumn(['locked_by', 'locked_at']));
    }
};
