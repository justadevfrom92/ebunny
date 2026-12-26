<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Payment;
use Illuminate\Support\Carbon;

/** A payment of the same amount on the same account today (made or pending): asked about before a second one goes through. */
class DuplicatePayment
{
    public static function find(Customer $c, float $amount): ?Payment
    {
        return Payment::where('customer_id', $c->id)->whereDate('paid_on', today()->toDateString())->whereIn('status', ['Success', 'Pending'])
            ->whereNull('reversed_at')->whereBetween('amount', [round($amount, 2) - 0.004, round($amount, 2) + 0.004])->latest('id')->first();
    }

    public static function message(Payment $p, bool $customer = false): string
    {
        $when = $p->paid_time ? ' at '.Carbon::parse($p->paid_time)->format('g:i A') : '';

        return ($customer ? 'You already made' : 'A').' $'.number_format((float) $p->amount, 2).' payment '.($customer ? '' : 'was already made ').'today'.$when.' ('.$p->status.').';
    }
}
