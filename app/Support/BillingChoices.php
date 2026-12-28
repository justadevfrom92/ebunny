<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Holiday;
use Illuminate\Support\Carbon;

/**
 * Billing choices a customer makes in My Account (or staff make for them in Corral):
 *  - Balanced Billing: the same amount every month, the average of their last 12 bills (rounded up to the dollar),
 *    set when they join. It needs at least 3 bills to work out.
 *  - Due date: the day of the month their bill is due (1 – 28). A due date on a weekend or a holiday that moves due
 *    dates (Sheriff → Holidays) is the next business day.
 */
class BillingChoices
{
    public const MIN_BILLS = 3;

    /** [amount, bills averaged] or [null, bills] when there aren't enough bills yet */
    public static function balanced(Customer $c): array
    {
        $amounts = $c->bills()->latest('billed_on')->limit(12)->pluck('amount');
        if ($amounts->count() < self::MIN_BILLS) {
            return [null, $amounts->count()];
        }

        return [(float) ceil($amounts->avg()), $amounts->count()];
    }

    /** Joining Balanced Billing: lock in today's amount */
    public static function startBalanced(Customer $c): void
    {
        [$amount] = self::balanced($c);
        $c->update(['balanced_amount' => $amount, 'balanced_since' => today()]);
    }

    public static function stopBalanced(Customer $c): void
    {
        $c->update(['balanced_amount' => null, 'balanced_since' => null]);
    }

    /** "the 15th" */
    public static function dayLabel(int $day): string
    {
        return 'the '.Carbon::create(2001, 1, $day)->format('jS');
    }

    /** When their next bill is due: their chosen day (the next one from today), else the date on file; moved off weekends and holidays */
    public static function nextDue(Customer $c, ?Carbon $from = null): ?Carbon
    {
        $d = self::rawDue($c, $from);

        return $d ? Holiday::nextBusinessDay($d) : null;
    }

    /** The due date before it's moved off a weekend or holiday */
    public static function rawDue(Customer $c, ?Carbon $from = null): ?Carbon
    {
        $from = ($from ?? today())->copy()->startOfDay();
        if ($c->bill_due_day) {
            $d = $from->copy()->day(min($c->bill_due_day, $from->daysInMonth));
            if ($d->lt($from)) {
                $d = $from->copy()->startOfMonth()->addMonthNoOverflow()->day($c->bill_due_day);
            }
        } elseif ($c->due_date) {
            $d = $c->due_date->copy();
        } else {
            return null;
        }

        return $d;
    }

    /** Why the due date moved, or null: "Moved from Fri 12/25 (Christmas Day)" */
    public static function movedNote(Customer $c, ?Carbon $from = null): ?string
    {
        $from = ($from ?? today())->copy()->startOfDay();
        $due = self::nextDue($c, $from);
        if (! $due) {
            return null;
        }
        $raw = $c->bill_due_day ? $due->copy()->day(1)->day(min($c->bill_due_day, $due->daysInMonth)) : $c->due_date?->copy();
        if ($raw && $raw->gt($due)) {   // the chosen day was last month (the move crossed into a new month)
            $raw->subMonthNoOverflow();
        }
        if (! $raw || $raw->isSameDay($due)) {
            return null;
        }
        $holiday = Holiday::whereDate('date', $raw->toDateString())->value('name');

        return 'Moved from '.$raw->format('D n/j').' ('.($holiday ?: 'weekend').')';
    }

    /** The customer chose to skip AutoPay for the bill due that day (My Account → Payment Methods); they pay that one another way */
    public static function autopaySkipped(Customer $c, ?Carbon $due): bool
    {
        return $due && $c->autopay_skip_due && $c->autopay_skip_due->isSameDay($due);
    }
}
