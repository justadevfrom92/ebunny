<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * No SSNs or card numbers are kept anywhere: the customer SSN column and the "hidden details shown" log go,
 * and SSN, card number and CVV values are wiped from the original-system records (data_items) and caller checks.
 */
return new class extends Migration
{
    private const KEYS = ['ssn', 'ssn_last4', 'cc_acct', 'cvv', 'card_number'];

    public function up(): void
    {
        if (Schema::hasColumn('customers', 'ssn_last4')) {
            Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('ssn_last4'));
        }
        Schema::dropIfExists('sensitive_reveals');

        DB::table('data_items')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $r) {
                $d = json_decode($r->data, true);
                if (is_array($d) && array_intersect(array_keys($d), self::KEYS)) {
                    DB::table('data_items')->where('id', $r->id)->update(['data' => json_encode(array_diff_key($d, array_flip(self::KEYS)))]);
                }
            }
        });
        DB::table('caller_checks')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $r) {
                $c = json_decode($r->checks, true);
                if (is_array($c) && in_array('ssn', $c, true)) {
                    DB::table('caller_checks')->where('id', $r->id)->update(['checks' => json_encode(array_values(array_diff($c, ['ssn'])))]);
                }
            }
        });
    }

    public function down(): void
    {
        // Removed on purpose: nothing comes back.
    }
};
