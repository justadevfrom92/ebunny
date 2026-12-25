<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The charges on each bill (energy, base charge, delivery, credits, fees, taxes), so "Why is my bill different?" can
 * compare real charges. Bills from the Utilibill export bring their own lines; older bills get them worked out from
 * the plan rate, base charge and delivery charges in effect for that bill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);                // energy, base, delivery_kwh, delivery_fixed, credit, fee, charge, tax, other
            $table->string('label', 120);
            $table->decimal('quantity', 12, 3)->nullable();   // kWh for per-kWh charges
            $table->decimal('rate', 12, 6)->nullable();       // $ per kWh, or the tax rate
            $table->decimal('amount', 10, 2);
            $table->foreignId('ledger_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->date('bill_shock_on')->nullable();   // last bill shock alert (one per billing cycle)
        });
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->foreignId('bill_id')->nullable()->constrained()->nullOnDelete();   // the bill an applied credit or charge landed on
        });
    }

    public function down(): void
    {
        Schema::table('ledger_entries', fn (Blueprint $table) => $table->dropConstrainedForeignId('bill_id'));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('bill_shock_on'));
        Schema::dropIfExists('bill_charges');
    }
};
