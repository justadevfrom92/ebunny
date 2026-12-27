<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contact attempts, late fee skips, birthdays, call back windows, EFL printed prices, sign-up reviews and idle sign-out per role.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Each call, text or email try to reach a customer, with how it went (Corral account page)
        Schema::create('contact_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('method', 20);       // call | text | email
            $t->string('outcome', 40);
            $t->string('note', 300)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['customer_id', 'created_at']);
        });

        // Accounts staff chose to keep from getting a late fee for one due date (Caboose → Late Fee Preview)
        Schema::create('late_fee_skips', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->date('due_on');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('reason', 300);
            $t->timestamp('created_at')->nullable();
            $t->unique(['customer_id', 'due_on']);
        });

        // Birthday (month and day only) for Bounty birthday stars; the first-bill explainer sent once
        Schema::table('customers', function (Blueprint $t) {
            $t->unsignedTinyInteger('birth_month')->nullable();
            $t->unsignedTinyInteger('birth_day')->nullable();
            $t->timestamp('first_bill_explained_at')->nullable();
        });

        // A call back window: call_at is the start, call_until the end
        Schema::table('callbacks', fn (Blueprint $t) => $t->timestamp('call_until')->nullable());

        // The prices printed on a plan's EFL, by utility area, to check against the live rates
        Schema::create('efl_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $t->foreignId('market_id')->constrained()->cascadeOnDelete();
            $t->decimal('kwh500', 6, 1);
            $t->decimal('kwh1000', 6, 1);
            $t->decimal('kwh2000', 6, 1);
            $t->date('effective_on');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['plan_id', 'market_id']);
        });

        // Sign-ups held for a look before the order goes to the utility (same card, phone or device)
        Schema::create('signup_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->unique()->constrained()->cascadeOnDelete();
            $t->json('reasons');
            $t->string('status', 20)->default('open')->index();   // open | cleared | stopped
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('note', 300)->nullable();
            $t->timestamps();
        });

        // Minutes of no activity before staff in this role are signed out (empty = the default in config)
        Schema::table('roles', fn (Blueprint $t) => $t->unsignedSmallInteger('idle_minutes')->nullable());

        // Bounty → Earning Rules: birthday and sign-up anniversary stars (amounts are defaults to confirm; change them there)
        foreach ([['birthday', 'Birthday', 25], ['anniversary', 'Anniversary', 50]] as [$key, $label, $stars]) {
            DB::table('reward_rules')->insertOrIgnore(['key' => $key, 'label' => $label, 'stars' => $stars, 'per_dollar' => false, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('reward_rules')->whereIn('key', ['birthday', 'anniversary'])->delete();
        Schema::table('roles', fn (Blueprint $t) => $t->dropColumn('idle_minutes'));
        Schema::dropIfExists('signup_reviews');
        Schema::dropIfExists('efl_prices');
        Schema::table('callbacks', fn (Blueprint $t) => $t->dropColumn('call_until'));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['birth_month', 'birth_day', 'first_bill_explained_at']));
        Schema::dropIfExists('late_fee_skips');
        Schema::dropIfExists('contact_attempts');
    }
};
