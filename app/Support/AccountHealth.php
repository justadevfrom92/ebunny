<?php

namespace App\Support;

use App\Models\BillDispute;
use App\Models\Customer;
use App\Models\Note;
use App\Models\Payment;
use App\Models\SupportTicket;

/**
 * Account health, 0–100: starts at 100 and loses points for past-due balances, failed payments, late bills,
 * complaints and disputes, open tickets and a sharp jump in usage (weights in config corral.health).
 * ['score' => int, 'band' => [label, tone], 'reasons' => [[text, points], …]]
 */
class AccountHealth
{
    public static function for(Customer $c): array
    {
        $w = config('corral.health');
        $reasons = [];
        $add = function (string $text, int $points) use (&$reasons) {
            if ($points) {
                $reasons[] = [$text, $points];
            }
        };

        if ($b = PastDue::bill($c)) {
            $add('Past due since '.$b->due_on->format('n/j/Y'), -$w['past_due']);
        }
        $failed = Payment::where('customer_id', $c->id)->where('status', 'Failed')->where('created_at', '>=', now()->subDays(90))->count();
        $add($failed.' failed '.str('payment')->plural($failed).' in 90 days', -min($w['failed_max'], $failed * $w['failed_each']));
        $late = $c->bills()->orderByDesc('billed_on')->limit(6)->get()->filter(fn ($b) => $b->due_on && $b->due_on->lt(today()) && ! $b->ontime)->count();
        $add($late.' of the last 6 bills paid late', -min($w['late_max'], $late * $w['late_each']));
        $complaints = Note::where('customer_id', $c->id)->where('category', 'Complaint')->where('created_at', '>=', now()->subDays(180))->count()
            + BillDispute::where('customer_id', $c->id)->where('created_at', '>=', now()->subDays(180))->count();
        $add($complaints.' '.str('complaint')->plural($complaints).' or disputes in 6 months', -min($w['complaint_max'], $complaints * $w['complaint_each']));
        $tickets = SupportTicket::active()->where('customer_id', $c->id)->count();
        $add($tickets.' open '.str('ticket')->plural($tickets), -min($w['ticket_max'], $tickets * $w['ticket_each']));
        $bills = $c->bills()->orderByDesc('billed_on')->limit(4)->get();
        if ($bills->count() === 4 && ($avg = $bills->slice(1)->avg('kwh')) > 0 && ($up = ($bills[0]->kwh - $avg) / $avg * 100) >= $w['usage_jump_pct']) {
            $add('Usage up '.round($up).'% over the 3 bills before', -$w['usage_jump']);
        }
        if ($c->autopay) {
            $add('On AutoPay', $w['autopay']);
        }
        $score = max(0, min(100, 100 + array_sum(array_column($reasons, 1))));

        return ['score' => $score, 'band' => $score >= $w['good'] ? ['Healthy', 'ok'] : ($score >= $w['watch'] ? ['Watch', 'warn'] : ['At risk', 'bad']), 'reasons' => $reasons];
    }
}
