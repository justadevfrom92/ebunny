<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\PlanTerm;
use App\Services\AccountActions;
use App\Support\Renewals;
use Illuminate\Support\Facades\DB;

/**
 * Daily: remind customers their contract is ending, 60, 30 and 14 days before (config corral.renewal_reminders),
 * with their best renewal price and where to renew. An email, plus a routine text to a mobile number. Each once.
 * Skipped once they've renewed (a pending plan) or aren't on flow.
 */
class RenewalReminders extends TrackedCommand
{
    protected $signature = 'et:renewal-reminders {--user= : ID of the admin who ran it}';

    protected $description = 'Send contract renewal reminders (60, 30, 14 days before)';

    protected function work(): array
    {
        $stages = collect(config('corral.renewal_reminders'))->sortDesc()->values();
        $sent = 0;
        PlanTerm::with(['customer', 'plan'])->where('status', 'current')->whereBetween('contract_end', [today(), today()->addDays($stages->max())])
            ->chunkById(200, function ($terms) use ($stages, &$sent) {
                foreach ($terms as $t) {
                    $c = $t->customer;
                    if (! $c || $c->status !== 'Good - On Flow' || $c->planTerms()->where('status', 'pending')->exists()) {
                        continue;
                    }
                    $daysLeft = (int) today()->diffInDays($t->contract_end, false);
                    // The nearest stage they've reached and not been sent (a missed day still sends that stage once)
                    $stage = $stages->filter(fn ($s) => $daysLeft <= $s)->min();
                    if ($stage === null || DB::table('renewal_reminders')->where('plan_term_id', $t->id)->where('days_before', $stage)->exists()) {
                        continue;
                    }
                    $this->remind($c, $t, $daysLeft, $stage);
                    $sent++;
                }
            });

        return ['OK', $sent ? $sent.' renewal '.str('reminder')->plural($sent).' sent.' : 'No renewal reminders due.'];
    }

    private function remind(Customer $c, PlanTerm $t, int $daysLeft, int $stage): void
    {
        $best = Renewals::offers($c)->sortBy('price')->first();
        $offer = $best ? ' Renew on '.$best['plan']->name.' at '.number_format($best['price'], 1).'¢/kWh (avg. at 1,000 kWh).' : '';
        $text = 'Hi '.($c->first_name ?: 'there').', your '.($t->plan?->name ?? 'electricity').' contract ends '.$t->contract_end->format('n/j/Y')
            .' ('.$daysLeft.' '.str('day')->plural($daysLeft).').'.$offer.' Renew in My Account → Plan & Services: '.route('myaccount.plan');
        $actions = new AccountActions($c, null, 'System');
        $actions->alert('Email', 'Renewal reminder ('.$stage.' days)', $text);
        $by = 'email';
        if ($c->phone_type === 'mobile' && $c->phone) {
            $actions->alert('SMS', 'Renewal reminder ('.$stage.' days)', $text);   // routine: 9 AM - 8 PM their time
            $by = 'email+text';
        }
        DB::table('renewal_reminders')->insert(['customer_id' => $c->id, 'plan_term_id' => $t->id, 'days_before' => $stage, 'sent_by' => $by, 'created_at' => now()]);
        $c->notes()->create(['author' => 'System', 'category' => 'Contact', 'action' => 'Renewal Reminder', 'priority' => 'Low',
            'body' => $stage.'-day renewal reminder sent by '.str_replace('+', ' and ', $by).': contract ends '.$t->contract_end->format('n/j/Y').'.'.$offer]);
    }
}
