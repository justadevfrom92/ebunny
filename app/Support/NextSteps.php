<?php

namespace App\Support;

use App\Models\BillDispute;
use App\Models\Callback;
use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\SupportTicket;

/** What staff should do next on an account, from its state: [['text' => …, 'url' => …, 'tone' => bad|warn|''], …], most urgent first. */
class NextSteps
{
    public static function for(Customer $c): array
    {
        $steps = [];
        $act = fn (string $a) => route('corral.customers.action', [$c, $a]);
        $show = fn (string $hash) => route('corral.customers.show', $c).'#'.$hash;

        if (Hardship::active($c)) {
            $steps[] = ['text' => 'Hardship hold ('.Hardship::REASONS[$c->hardship_reason].') until '.$c->hardship_until->format('n/j/Y').': past-due reminders and disconnect notices are paused.', 'url' => $show('hardship'), 'tone' => 'warn'];
        }
        if ($b = PastDue::bill($c)) {
            $steps[] = ['text' => '$'.number_format((float) $c->balance, 2).' past due since '.$b->due_on->format('n/j/Y').'. Take a payment, or set up a payment arrangement.', 'url' => $act('payment-arrangement'), 'tone' => 'bad'];
        }
        if ($c->status === 'Pending - Deposit Due') {
            $steps[] = ['text' => 'Service is waiting on the deposit'.((float) $c->deposit_due ? ' ($'.number_format((float) $c->deposit_due, 2).')' : '').'. Take the payment to move the order along.', 'url' => $act('make-payment'), 'tone' => 'warn'];
        }
        $last = Payment::where('customer_id', $c->id)->latest('id')->first();
        if ($last && $last->status === 'Failed' && $last->created_at->gte(now()->subDays(30))) {
            $steps[] = ['text' => 'The last payment ($'.number_format((float) $last->amount, 2).' on '.$last->paid_on->format('n/j').') failed. Ask for another payment method.', 'url' => $show('payments'), 'tone' => 'bad'];
        }
        if (($o = ServiceOrder::for($c)) && $o['stuck'] && ! $o['complete']) {
            $steps[] = ['text' => 'Service order is stuck: '.$o['stuck'], 'url' => $show('service-order'), 'tone' => 'bad'];
        }
        if ($d = BillDispute::where('customer_id', $c->id)->where('status', 'open')->first()) {
            $steps[] = ['text' => 'Bill dispute #'.$d->id.' is open: past-due steps are paused until it\'s settled.', 'url' => route('corral.disputes.show', $d), 'tone' => 'warn'];
        }
        if ($cb = Callback::open()->where('customer_id', $c->id)->orderBy('call_at')->first()) {
            $steps[] = ['text' => 'Call back booked for '.$cb->call_at->setTimezone('America/Chicago')->format('D n/j g:i A').' ('.$cb->reason.').', 'url' => route('corral.callbacks'), 'tone' => $cb->call_at->isPast() ? 'bad' : ''];
        }
        $bill = $c->bills()->orderByDesc('billed_on')->first();
        if ($bill && ($e = ContactLog::where('bill_id', $bill->id)->where('template', BillDelivery::TEMPLATE)->latest('id')->first()) && in_array($e->stage(), ['dropped', 'suppressed'], true)) {
            $steps[] = ['text' => 'The latest bill email didn\'t get through ('.(BillDelivery::STAGES[$e->stage()][0]).'). Check the email address, then resend it.', 'url' => $show('bills'), 'tone' => 'warn'];
        }
        $term = $c->planTerms()->where('status', 'current')->whereNotNull('contract_end')->whereDate('contract_end', '>=', today())->whereDate('contract_end', '<=', today()->addDays(30))->first();
        if ($term) {
            $steps[] = ['text' => 'Plan ends '.$term->contract_end->format('n/j/Y').'. Offer a renewal.', 'url' => $show('plans'), 'tone' => ''];
        }
        if ($n = SupportTicket::active()->where('customer_id', $c->id)->count()) {
            $steps[] = ['text' => $n.' open '.str('ticket')->plural($n).'.', 'url' => route('ranger.tickets', ['q' => $c->account]), 'tone' => ''];
        }

        return $steps;
    }
}
