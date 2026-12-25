<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\CustomerFlag;
use App\Models\User;
use App\Services\AccountActions;
use App\Support\CustomerText;

/**
 * Critical care certifications: remind the customer before the flag's end date (config corral.critical_care.remind_days),
 * and tell Leads once when it has passed. The flag stays on: a Lead decides (Corral → Critical Care).
 */
class CriticalCareRenewalsCommand extends TrackedCommand
{
    protected $signature = 'et:critical-care-renewals {--user= : ID of the admin who ran it}';

    protected $description = 'Remind critical care customers to renew, and tell Leads when a certification ends';

    protected function work(): array
    {
        $flag = config('corral.critical_care.flag');
        $reminded = 0;
        $expired = 0;
        CustomerFlag::with('customer')->where('flag', $flag)->whereNull('removed_at')->whereNotNull('expires_on')
            ->where('expires_on', '>=', today())->where('expires_on', '<=', today()->addDays(config('corral.critical_care.remind_days')))->whereNull('reminded_on')
            ->each(function (CustomerFlag $f) use (&$reminded) {
                $c = $f->customer;
                $text = CustomerText::get($c, 'critical_care_renewal', ['date' => $f->expires_on->format('n/j/Y'), 'phone' => config('brand.phone')]);
                $a = new AccountActions($c, null, 'System');
                $c->email ? $a->alert('Email', 'Critical care renewal', $text) : $a->alert('SMS', 'Critical care renewal', $text);
                $f->update(['reminded_on' => today()]);
                $c->notes()->create(['author' => 'System', 'category' => 'Contact', 'body' => 'Reminded to renew critical care (ends '.$f->expires_on->format('n/j/Y').').']);
                $reminded++;
            });

        $leads = User::where('active', true)->get()->filter(fn ($u) => $u->isLead());
        CustomerFlag::with('customer')->where('flag', $flag)->whereNull('removed_at')->where('expires_on', '<', today())->whereNull('expiry_noticed_at')
            ->each(function (CustomerFlag $f) use ($leads, &$expired) {
                AdminNotification::notify($leads, 'critical-care', 'Critical care ended for '.$f->customer->account, $f->customer->name.'\'s certification ended '.$f->expires_on->format('n/j/Y').'. The flag is still on until someone renews or removes it.', route('corral.critical-care'));
                $f->update(['expiry_noticed_at' => now()]);
                $expired++;
            });

        return ['OK', $reminded.' '.str('reminder')->plural($reminded).' sent, '.$expired.' ended '.str('certification')->plural($expired).' sent to Leads.'];
    }
}
