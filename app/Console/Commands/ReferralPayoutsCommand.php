<?php

namespace App\Console\Commands;

use App\Support\ReferralPayouts;

/** Daily: Refer-a-Friend bill credits for friends whose service is now on. */
class ReferralPayoutsCommand extends TrackedCommand
{
    protected $signature = 'et:referral-payouts {--user= : ID of the admin who ran it}';

    protected $description = 'Refer-a-Friend bill credits, to the friend and the customer who referred them, once the friend\'s service is on';

    protected function work(): array
    {
        $paid = 0;
        ReferralPayouts::due()->chunkById(200, function ($friends) use (&$paid) {
            foreach ($friends as $f) {
                ReferralPayouts::pay($f) && $paid++;
            }
        });

        return ['OK', $paid ? $paid.' referral '.($paid === 1 ? 'credit' : 'credits').' paid ($'.number_format(ReferralPayouts::amount(), 2).' each to the friend and the referrer).' : 'No referral credits due.'];
    }
}
