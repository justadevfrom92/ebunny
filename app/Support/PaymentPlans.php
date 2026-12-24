<?php

namespace App\Support;

use App\Models\Payment;
use App\Models\PaymentPlan;
use Illuminate\Support\Collection;

/** Keeping payment plans up to date: payments pay installments in order, late ones are missed. */
class PaymentPlans
{
    /** Successful payments made since the plan started pay its installments, oldest first. Returns how many were newly paid. */
    public static function applyPayments(PaymentPlan $plan): int
    {
        $total = (float) Payment::where('customer_id', $plan->customer_id)->where('status', 'Success')
            ->whereDate('paid_on', '>=', $plan->created_at->toDateString())->sum('amount');
        $covered = 0.0;
        $n = 0;
        foreach ($plan->installments as $i) {
            $covered += (float) $i->amount;
            if ($covered > $total + 0.001) {
                break;
            }
            if (! $i->paid_at) {
                $i->update(['paid_at' => now()]);
                $n++;
            }
        }
        self::settle($plan);

        return $n;
    }

    /** Installments still unpaid after their due date become missed (once). Returns the newly missed ones. */
    public static function markMissed(PaymentPlan $plan): Collection
    {
        $late = $plan->installments->filter(fn ($i) => ! $i->paid_at && ! $i->missed_at && $i->due_on->lt(today()));
        foreach ($late as $i) {
            $i->update(['missed_at' => now()]);
            $plan->customer->notes()->create(['author' => 'System', 'category' => 'Billing', 'priority' => 'High',
                'body' => $plan->kind.' #'.$plan->id.': installment '.$i->number.' of $'.number_format((float) $i->amount, 2).' due '.$i->due_on->format('n/j/Y').' was missed.']);
        }
        self::settle($plan);

        return $late->values();
    }

    /** Completed when every installment is paid; missed while one is missed and unpaid. */
    public static function settle(PaymentPlan $plan): void
    {
        $left = $plan->installments->whereNull('paid_at');
        $status = $left->isEmpty() ? 'completed' : ($left->whereNotNull('missed_at')->isNotEmpty() ? 'missed' : 'active');
        if ($status !== $plan->status) {
            $plan->update(['status' => $status]);
        }
    }
}
