<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Refund;
use App\Services\AccountActions;
use App\Support\CustomerReminders;
use App\Support\CustomerText;
use App\Support\Feature;

/**
 * Daily: keeps track of when each account's credit balance started, and once a credit of at least
 * config billing.credit_refund_offer.min_amount has lasted its days, offers it back once (text or email).
 */
class CreditRefundOffersCommand extends TrackedCommand
{
    protected $signature = 'et:credit-refund-offers {--user= : ID of the admin who ran it}';

    protected $description = 'Offer long-standing credit balances back to customers';

    protected function work(): array
    {
        if (! Feature::on('credit_refund_offers')) {
            return ['OK', 'Credit refund offers are turned off (Sheriff → Feature Switches).'];
        }
        $cfg = config('billing.credit_refund_offer');
        // A balance back at zero or owing: the next credit starts fresh
        Customer::where('balance', '>=', 0)->whereNotNull('credit_since')->update(['credit_since' => null, 'credit_offer_sent_at' => null]);
        Customer::where('balance', '<', 0)->whereNull('credit_since')->update(['credit_since' => today()]);
        $n = 0;
        $due = Customer::where('balance', '<=', -(float) $cfg['min_amount'])->whereDate('credit_since', '<=', today()->subDays((int) $cfg['days']))
            ->whereNull('credit_offer_sent_at')->whereNull('merged_into_id')->get();
        foreach ($due as $c) {
            if (Refund::where('customer_id', $c->id)->where('kind', 'balance')->whereIn('status', ['requested', 'approved'])->exists()) {
                continue;
            }
            $body = CustomerText::get($c, 'credit_offer', ['amount' => number_format(abs((float) $c->balance), 2), 'url' => url('/myaccount/bill-and-payments/view-bills#credit-refund')]);
            $a = new AccountActions($c, null, 'System');
            if ($c->phone && CustomerReminders::textable($c)) {
                $a->alert('SMS', 'Credit refund offer', $body);
            } elseif ($c->email && ! $c->email_bounced_at) {
                $a->alert('Email', 'Credit refund offer', $body);
            } else {
                continue;
            }
            $c->forceFill(['credit_offer_sent_at' => now()])->save();
            $n++;
        }

        return ['OK', $n ? $n.' credit refund '.str('offer')->plural($n).' sent.' : 'No credit balances due an offer.'];
    }
}
