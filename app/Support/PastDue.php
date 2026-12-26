<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\BillDispute;
use App\Models\Customer;
use App\Models\DisconnectHold;
use App\Models\PastDueNotice;
use App\Models\PaymentPlan;
use App\Models\WorkItem;
use App\Services\AccountActions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What happens after a bill goes unpaid past its due date (config billing.past_due), and when. */
class PastDue
{
    /** The oldest unpaid bill past its due date, when the balance is at least the minimum. */
    public static function bill(Customer $c): ?Bill
    {
        if ((float) $c->balance < (float) config('billing.past_due.min_balance')) {
            return null;
        }

        return Bill::where('customer_id', $c->id)->whereNull('paid_on')->whereNotNull('due_on')->whereDate('due_on', '<', today())->orderBy('due_on')->first();
    }

    /** The date disconnection becomes possible: notice_days after the disconnect notice (sent or scheduled). */
    public static function disconnectOn(Bill $b): Carbon
    {
        $sent = PastDueNotice::where('bill_id', $b->id)->where('step', self::stepWith('notice'))->value('created_at');
        $notice = $sent ? Carbon::parse($sent)->startOfDay() : self::dateFor($b, self::stepWith('notice'));

        // Not on a disconnect hold day for their ZIP (Caboose → Disconnect Holds): the next day after the hold
        $day = DisconnectHold::nextOpenDay($notice->copy()->addDays((int) config('billing.past_due.notice_days')), $b->customer?->zip);

        // Not before a hardship hold on the account ends
        return $b->customer && Hardship::active($b->customer) && $day->lte($b->customer->hardship_until) ? $b->customer->hardship_until->copy()->addDay() : $day;
    }

    private static function stepWith(string $kind): ?string
    {
        return collect(config('billing.past_due.steps'))->search(fn ($s) => $s[2] === $kind) ?: null;
    }

    private static function dateFor(Bill $b, ?string $step): Carbon
    {
        return $b->due_on->copy()->startOfDay()->addDays((int) (config('billing.past_due.steps.'.$step)[1] ?? 0));
    }

    /**
     * The steps for this bill, each with its date and whether it happened:
     * [key, label, date, kind, done (Carbon|null)], plus the due date first and the disconnect date.
     */
    public static function timeline(Bill $b): Collection
    {
        $done = PastDueNotice::where('bill_id', $b->id)->pluck('created_at', 'step');
        $rows = collect([['key' => 'due', 'label' => 'Bill due', 'date' => $b->due_on->copy(), 'kind' => 'due', 'done' => $b->due_on]]);
        foreach (config('billing.past_due.steps') as $key => [$label, , $kind]) {
            $at = $done->get($key);
            $rows->push(['key' => $key, 'label' => $label, 'date' => $at ? Carbon::parse($at) : self::dateFor($b, $key), 'kind' => $kind, 'done' => $at ? Carbon::parse($at) : null]);
        }
        $off = self::disconnectOn($b);
        $rows->push(['key' => 'disconnect', 'label' => 'Disconnection possible on or after', 'date' => $off, 'kind' => 'disconnect', 'done' => null]);

        return $rows->sortBy(fn ($r) => $r['date']->timestamp)->values();
    }

    /** Daily: do the latest step that's due for each past-due bill (earlier missed steps are marked skipped, not sent late). */
    public static function run(Customer $c): ?string
    {
        if (! $b = self::bill($c)) {
            return null;
        }
        // An active payment arrangement or deferred plan pauses the steps (config billing.past_due.pause_for_payment_plan)
        if (config('billing.past_due.pause_for_payment_plan') && PaymentPlan::where('customer_id', $c->id)->where('status', 'active')->exists()) {
            return null;
        }
        // A hardship hold (Corral, Leads) pauses the steps until it ends
        if (Hardship::active($c)) {
            return null;
        }
        // An open bill dispute pauses the steps until it's settled (config billing.dispute_days)
        if (BillDispute::where('customer_id', $c->id)->where('status', 'open')->exists()) {
            return null;
        }
        $hold = DisconnectHold::coveringDay(today(), $c->zip);
        $days = (int) $b->due_on->copy()->startOfDay()->diffInDays(today());
        $done = PastDueNotice::where('bill_id', $b->id)->pluck('step')->all();
        $due = collect(config('billing.past_due.steps'))->filter(fn ($s, $k) => $s[1] <= $days && ! in_array($k, $done, true));
        if ($due->isEmpty()) {
            return null;
        }
        $key = $due->keys()->last();
        // During a disconnect hold only plain reminders go out; notices and the disconnect review wait for it to end
        if ($hold && $due[$key][2] !== 'message') {
            return null;
        }
        foreach ($due->keys() as $k) {
            PastDueNotice::create(['customer_id' => $c->id, 'bill_id' => $b->id, 'step' => $k, 'created_at' => now()]);
        }
        [$label, , $kind] = $due[$key];
        $params = ['amount' => number_format((float) $b->amount, 2), 'balance' => number_format((float) $c->balance, 2), 'due' => $b->due_on->format('n/j/Y'),
            'account' => $c->account, 'url' => route('myaccount.pay'), 'phone' => config('brand.phone'), 'date' => self::disconnectOn($b)->format('n/j/Y')];

        if ($kind === 'queue') {
            WorkItem::firstOrCreate(['queue' => 'past-due-disconnects', 'customer_id' => $c->id, 'resolved_at' => null],
                ['summary' => 'Bill '.$b->reference.' due '.$b->due_on->format('n/j/Y').', $'.number_format((float) $c->balance, 2).' past due. Disconnect notice date: '.self::disconnectOn($b)->format('n/j/Y').'.']);
        } else {
            $text = CustomerText::get($c, $kind === 'message' ? 'past_due_reminder' : 'past_due_'.$kind, $params);
            $a = new AccountActions($c, null, 'System');
            if ($c->email) {
                $a->alert('Email', $label, $text);
            }
            if (CustomerReminders::textable($c)) {
                $a->alert('SMS', $label, $text);   // routine: inside their text window
            }
        }
        $c->notes()->create(['author' => 'System', 'category' => 'Billing', 'action' => $label, 'priority' => $kind === 'message' ? 'Low' : 'High',
            'body' => $label.' for bill '.$b->reference.' (due '.$b->due_on->format('n/j/Y').', balance $'.number_format((float) $c->balance, 2).')'
                .($kind === 'queue' ? ': added to Past Due Disconnects for review.' : '. Disconnection possible on or after '.self::disconnectOn($b)->format('n/j/Y').'.')]);

        return $label;
    }
}
