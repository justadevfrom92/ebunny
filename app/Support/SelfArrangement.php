<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\PaymentPlan;
use App\Services\AccountActions;
use Illuminate\Support\Carbon;

/**
 * My Account → Payment Arrangement (config billing.self_arrangement): a past-due customer owing at least the minimum,
 * with no active plan and none set up themselves in the last year, splits their balance into 2..max installments.
 * Same arrangement as Corral's (flag, product, queue); past-due steps pause while it's active.
 */
class SelfArrangement
{
    /** Why they can't set one up (null when they can) */
    public static function whyNot(Customer $c): ?string
    {
        $cfg = config('billing.self_arrangement');

        return match (true) {
            ! PastDue::bill($c) => 'Your account isn\'t past due.',
            (float) $c->balance < (float) $cfg['min_balance'] => 'Payment arrangements start at $'.number_format($cfg['min_balance'], 0).'.',
            PaymentPlan::where('customer_id', $c->id)->where('status', 'active')->exists() => 'You already have a payment arrangement.',
            PaymentPlan::where('customer_id', $c->id)->where('source', 'My Account')->where('created_at', '>=', now()->subDays($cfg['once_per_days']))->exists() => 'You set up a payment arrangement in the last year. Call '.config('brand.phone').' and we\'ll help.',
            default => null,
        };
    }

    public static function firstDue(): Carbon
    {
        return today()->addDays((int) config('billing.self_arrangement.first_due_days'));
    }

    /** The choices: installments => each amount (cents left over go on the first) */
    public static function options(Customer $c): array
    {
        $cents = (int) round((float) $c->balance * 100);

        return collect(range(2, max(2, (int) config('billing.self_arrangement.max_installments'))))
            ->mapWithKeys(fn ($n) => [$n => intdiv($cents, $n) / 100])->all();
    }

    public static function start(Customer $c, int $installments): PaymentPlan
    {
        (new AccountActions($c, null, 'My Account'))->paymentArrangement(['amount' => round((float) $c->balance, 2), 'installments' => $installments, 'date' => self::firstDue()->toDateString()]);
        $plan = PaymentPlan::where('customer_id', $c->id)->latest('id')->first();
        $plan->update(['source' => 'My Account']);
        $c->notes()->create(['author' => 'Customer', 'category' => 'Billing', 'body' => 'Set up a payment arrangement in My Account: $'.number_format((float) $plan->total, 2).' in '.$installments.' installments starting '.self::firstDue()->format('n/j/Y').'.']);

        return $plan;
    }
}
