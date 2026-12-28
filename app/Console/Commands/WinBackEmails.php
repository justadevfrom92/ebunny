<?php

namespace App\Console\Commands;

use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\WinBackOffer;
use App\Models\WinBackSend;
use App\Services\AccountActions;
use App\Support\Feature;
use App\Support\SurveyEmails;

/**
 * Daily: the win-back offers turned on in Rodeo go to former customers that many days after they left (up to two
 * weeks late, so nobody is missed). Marketing emails: only to customers who still get them, and never twice.
 */
class WinBackEmails extends TrackedCommand
{
    protected $signature = 'et:win-back {--user= : ID of the admin who ran it}';

    protected $description = 'Send win-back offers to former customers';

    protected function work(): array
    {
        if (! Feature::on('win_back_emails')) {
            return ['OK', 'Win-back emails are turned off (Sheriff → Feature Switches).'];
        }
        $sent = 0;
        foreach (WinBackOffer::where('active', true)->orderBy('days')->get() as $offer) {
            Customer::whereIn('status', SurveyEmails::LEAVING)->where('marketing_opt_in', true)->whereNotNull('email')
                ->whereBetween('updated_at', [now()->subDays($offer->days + 14), now()->subDays($offer->days)])
                ->whereDoesntHave('winBackSends', fn ($q) => $q->where('days', $offer->days))
                ->chunkById(200, function ($customers) use ($offer, &$sent) {
                    foreach ($customers as $c) {
                        (new AccountActions($c, null, 'System'))->alert('Email', 'Win-Back Offer ('.$offer->days.' days)', $offer->message($c));
                        WinBackSend::create(['customer_id' => $c->id, 'days' => $offer->days, 'offer' => $offer->offer, 'promo_code' => $offer->promo_code,
                            'contact_log_id' => ContactLog::where('customer_id', $c->id)->latest('id')->value('id'), 'created_at' => now()]);
                        $sent++;
                    }
                });
        }

        return ['OK', $sent ? $sent.' win-back '.str('email')->plural($sent).' sent.' : 'No former customers due a win-back email.'];
    }
}
