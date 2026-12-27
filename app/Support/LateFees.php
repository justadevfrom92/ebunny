<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\PaymentExtension;
use App\Models\PaymentPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Late Fee Preview (Caboose): accounts that will be charged a late fee on a given day, so staff can call first or skip
 * the fee. The fee is posted by the billing system, not here: this follows the rule in config billing.late_fee
 * (a percent of the unpaid balance, with a minimum, the day after the due date) and lists the skips for billing to read.
 */
class LateFees
{
    /** The due date whose unpaid balances get the fee on $feeDay */
    public static function dueDateFor(Carbon $feeDay): Carbon
    {
        return $feeDay->copy()->subDays((int) config('billing.late_fee.after_days'))->startOfDay();
    }

    public static function estimate(float $balance): float
    {
        $cfg = config('billing.late_fee');

        return round(max((float) $cfg['minimum'], $balance * (float) $cfg['percent'] / 100), 2);
    }

    /** Each account: customer, balance, the estimated fee and why it might not apply (extension, payment plan, hardship, skipped) */
    public static function preview(Carbon $feeDay): Collection
    {
        $due = self::dueDateFor($feeDay);
        $customers = Customer::whereDate('due_date', $due)->where('balance', '>', 0)->where('status', 'not like', 'Dropped%')->orderByDesc('balance')->get();
        $ids = $customers->pluck('id');
        $extended = PaymentExtension::whereIn('customer_id', $ids)->whereDate('to_date', '>', $due)->pluck('to_date', 'customer_id');
        $onPlan = PaymentPlan::whereIn('customer_id', $ids)->where('status', 'active')->pluck('customer_id')->flip();
        $skips = DB::table('late_fee_skips')->whereIn('customer_id', $ids)->whereDate('due_on', $due)->get()->keyBy('customer_id');

        return $customers->map(function (Customer $c) use ($extended, $onPlan, $skips) {
            $why = match (true) {
                isset($skips[$c->id]) => 'Skipped: '.$skips[$c->id]->reason,
                isset($extended[$c->id]) => 'Extension to '.Carbon::parse($extended[$c->id])->format('n/j'),
                isset($onPlan[$c->id]) => 'On a payment plan',
                Hardship::active($c) => 'Hardship hold',
                default => null,
            };

            return ['c' => $c, 'fee' => self::estimate((float) $c->balance), 'covered' => $why, 'skipped' => isset($skips[$c->id])];
        });
    }
}
