<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\TdspFee;
use App\Services\AccountActions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Delivery charge notices (Astro → Rate Change Notices): when a utility area has a new delivery charge
 * (Lando → Fees) starting within config billing.delivery_change.notice_days, every customer with service
 * there gets one text (or email) about it, logged per customer.
 */
class DeliveryChargeNotices
{
    /** Upcoming delivery charges that need notices: [fee, old fee or null, customers, sent] */
    public static function upcoming(): Collection
    {
        $cfg = config('billing.delivery_change');

        return TdspFee::with('market')->whereDate('effective_on', '>', today())->whereDate('effective_on', '<=', today()->addDays((int) $cfg['notice_days']))
            ->orderBy('effective_on')->get()
            ->map(function (TdspFee $f) use ($cfg) {
                $old = TdspFee::where('market_id', $f->market_id)->whereDate('effective_on', '<=', today())->orderByDesc('effective_on')->orderByDesc('id')->first();
                $up = ! $old || (float) $f->per_kwh > (float) $old->per_kwh || (float) $f->per_bill > (float) $old->per_bill;
                if (! $up && $cfg['increases_only']) {
                    return null;
                }
                $customers = Customer::where('market_id', $f->market_id)->whereIn('status', config('corral.weather_statuses'))->whereNull('merged_into_id')->get();

                return ['fee' => $f, 'old' => $old, 'customers' => $customers, 'sent' => DB::table('delivery_charge_notices')->where('tdsp_fee_id', $f->id)->count()];
            })->filter()->values();
    }

    /** Send the notices not sent yet; returns how many */
    public static function send(): int
    {
        if (! Feature::on('delivery_change_notices')) {
            return 0;
        }
        $n = 0;
        foreach (self::upcoming() as $u) {
            $f = $u['fee'];
            $done = DB::table('delivery_charge_notices')->where('tdsp_fee_id', $f->id)->pluck('customer_id')->flip();
            foreach ($u['customers'] as $c) {
                if (isset($done[$c->id])) {
                    continue;
                }
                $body = CustomerText::get($c, 'delivery_change', ['utility' => $f->market->short ?? $f->market->name ?? 'your utility', 'date' => $f->effective_on->format('n/j/Y'),
                    'kwh' => number_format((float) $f->per_kwh, 4), 'bill' => number_format((float) $f->per_bill, 2), 'url' => url('/myaccount/bill-and-payments')]);
                $a = new AccountActions($c, null, 'System');
                $channel = null;
                if ($c->phone && CustomerReminders::textable($c)) {
                    $a->alert('SMS', 'Delivery charge notice', $body);
                    $channel = 'SMS';
                } elseif ($c->email && ! $c->email_bounced_at) {
                    $a->alert('Email', 'Delivery charge notice', $body);
                    $channel = 'Email';
                }
                DB::table('delivery_charge_notices')->insert(['customer_id' => $c->id, 'tdsp_fee_id' => $f->id, 'old_per_kwh' => $u['old']?->per_kwh, 'new_per_kwh' => $f->per_kwh,
                    'old_per_bill' => $u['old']?->per_bill, 'new_per_bill' => $f->per_bill, 'effective_on' => $f->effective_on->toDateString(), 'channel' => $channel, 'created_at' => now()]);
                $n++;
            }
        }

        return $n;
    }
}
