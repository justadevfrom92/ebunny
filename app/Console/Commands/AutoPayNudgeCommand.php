<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\AccountActions;
use App\Support\AutoPayNudge;
use App\Support\CustomerReminders;

/** Weekly: suggest AutoPay to customers who paid their last few bills on time by hand and have a saved card (config billing.autopay_nudge). */
class AutoPayNudgeCommand extends TrackedCommand
{
    protected $signature = 'et:autopay-nudge {--user= : ID of the admin who ran it}';

    protected $description = 'Suggest AutoPay to customers paying on time by hand';

    protected function work(): array
    {
        $n = 0;
        Customer::where('autopay', false)->where('prepaid', false)->whereIn('status', config('corral.weather_statuses'))->has('paymentMethods')->each(function (Customer $c) use (&$n) {
            if (! AutoPayNudge::due($c)) {
                return;
            }
            $a = new AccountActions($c, null, 'System');
            $c->email ? $a->alert('Email', 'AutoPay reminder', AutoPayNudge::message($c)) : (CustomerReminders::textable($c) ? $a->alert('SMS', 'AutoPay reminder', AutoPayNudge::message($c)) : null);
            $c->forceFill(['autopay_nudged_at' => now()])->saveQuietly();
            $n++;
        });

        return ['OK', $n ? 'AutoPay suggested to '.$n.' '.str('customer')->plural($n).'.' : 'No one to suggest AutoPay to this week.'];
    }
}
