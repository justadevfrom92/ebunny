<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\PaymentPlan;
use App\Models\User;
use App\Support\PaymentPlans;

/**
 * Each morning: successful payments since a plan started pay its installments in order; an installment still unpaid
 * the day after it was due is missed, and whoever set up the plan (and the Leads) get a notification.
 */
class PaymentPlanCheck extends TrackedCommand
{
    protected $signature = 'et:payment-plans {--user= : ID of the admin who ran it}';

    protected $description = 'Mark payment plan installments paid or missed, and tell staff about missed ones';

    protected function work(): array
    {
        $paid = 0;
        $missed = collect();
        foreach (PaymentPlan::with(['installments', 'customer', 'user'])->whereIn('status', ['active', 'missed'])->get() as $plan) {
            $paid += PaymentPlans::applyPayments($plan);
            $missed = $missed->merge(PaymentPlans::markMissed($plan)->map(fn ($i) => [$plan, $i]));
        }
        if ($missed->isNotEmpty()) {
            $leads = User::with('role')->where('active', true)->get()->filter->isLead();
            foreach ($missed as [$plan, $i]) {
                $to = $leads->concat([$plan->user])->filter(fn ($u) => $u?->active)->unique('id');
                AdminNotification::notify($to, 'payment-plan', 'Missed payment: '.$plan->kind.' #'.$plan->id,
                    $plan->customer->name.' · '.$plan->customer->account.' · installment '.$i->number.' of $'.number_format((float) $i->amount, 2).' was due '.$i->due_on->format('n/j/Y'),
                    route('corral.payment-plans.show', $plan));
            }
        }

        return ['OK', $paid.' installments paid, '.$missed->count().' missed.'];
    }
}
