<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Support\SurveyEmails;
use Illuminate\Support\Facades\DB;

/**
 * Monthly: accounts closed longer than config corral.closed_cleanup.years with a zero balance and no
 * records hold have their personal details removed. Bills, payments and the account number stay for the books.
 */
class ClosedAccountCleanupCommand extends TrackedCommand
{
    protected $signature = 'et:closed-account-cleanup {--user= : ID of the admin who ran it}';

    protected $description = 'Remove personal details from long-closed accounts';

    /** Accounts the cleanup would take now */
    public static function due()
    {
        return Customer::whereIn('status', SurveyEmails::LEAVING)->whereNotNull('closed_on')
            ->whereDate('closed_on', '<=', today()->subYears((int) config('corral.closed_cleanup.years')))
            ->where('balance', 0)->whereNull('records_hold_at')->whereNull('anonymized_at');
    }

    protected function work(): array
    {
        if (! config('corral.closed_cleanup.on')) {
            return ['OK', 'Closed account cleanup is off (config corral.closed_cleanup.on).'];
        }
        $n = 0;
        self::due()->chunkById(200, function ($rows) use (&$n) {
            foreach ($rows as $c) {
                DB::transaction(function () use ($c) {
                    $c->forceFill(['name' => 'Closed Account #'.$c->id, 'first_name' => null, 'last_name' => null, 'email' => null, 'phone' => null, 'username' => null,
                        'ssn_last4' => null, 'ip' => null, 'ip_location' => null, 'address' => 'Removed', 'unit' => null, 'billing_street' => null, 'billing_unit' => null,
                        'authorized_users' => null, 'linked_accounts' => null, 'password' => null, 'remember_token' => null, 'birth_month' => null, 'birth_day' => null,
                        'contact_prefs' => null, 'hardship_note' => null, 'anonymized_at' => now()])->saveQuietly();
                    DB::table('payment_methods')->where('customer_id', $c->id)->update(['removed_at' => DB::raw('COALESCE(removed_at, CURRENT_TIMESTAMP)')]);
                    $c->notes()->create(['body' => 'Personal details removed: closed over '.config('corral.closed_cleanup.years').' years.', 'author' => 'System']);
                });
                $n++;
            }
        });

        return ['OK', $n ? $n.' closed '.str('account')->plural($n).' cleaned up.' : 'No closed accounts due for cleanup.'];
    }
}
