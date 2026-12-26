<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Where a customer's order to start service stands, built from its ERCOT transactions:
 * order received → credit and deposit → sent to the utility (814_01 switch / 814_16 move-in) → utility confirmed (814_04 / 814_05, with the start date)
 * → service on (867_04 first meter read) → first bill.
 */
class ServiceOrder
{
    public const REQUESTS = ['814_01' => 'Switch', '814_16' => 'Move-in'];

    public const RESPONSES = ['814_04', '814_05'];

    /** null when there's no order to show (no request and not pending) */
    public static function for(Customer $c): ?array
    {
        $tx = $c->relationLoaded('ercotTransactions') ? $c->ercotTransactions : $c->ercotTransactions()->get();
        $req = $tx->whereIn('trans_type', array_keys(self::REQUESTS))->sortByDesc('trans_date')->first();
        $status = (string) $c->status;
        if (! $req && ! str_starts_with($status, 'Pending') && $status !== 'Submitted') {
            return null;
        }
        $resp = $req ? $tx->whereIn('trans_type', self::RESPONSES)->filter(fn ($t) => $t->trans_date->gte($req->trans_date))->sortByDesc('trans_date')->first() : null;
        $read = $req ? $tx->where('trans_type', '867_04')->filter(fn ($t) => $t->trans_date->gte($req->trans_date))->sortBy('trans_date')->first() : null;
        $start = $resp?->scheduled_on ?? $req?->scheduled_on;
        $bill = $read ? $c->bills()->where('billed_on', '>=', $read->trans_date)->orderBy('billed_on')->first() : null;
        $credit = match ($status) {
            'Pending - Credit' => ['Waiting on the credit check', false],
            'Pending - Deposit Due' => ['Waiting on the deposit', false],
            default => ['Done', true],
        };
        $rejected = str_starts_with($status, 'Rejected');
        $cfg = config('corral.service_orders');
        $today = today();

        $steps = [
            ['key' => 'order', 'label' => 'Order received', 'done' => true, 'date' => $c->created_at?->copy()->startOfDay(), 'note' => null],
            ['key' => 'credit', 'label' => 'Credit check and deposit', 'done' => $credit[1], 'date' => null, 'note' => $credit[1] ? null : $credit[0]],
            ['key' => 'sent', 'label' => 'Sent to the utility', 'done' => (bool) $req, 'date' => $req?->trans_date, 'note' => $req ? self::REQUESTS[$req->trans_type].' request' : null],
            ['key' => 'confirmed', 'label' => $rejected ? 'Utility rejected it' : 'Utility confirmed', 'done' => (bool) $resp && ! $rejected, 'date' => $resp?->trans_date,
                'note' => $rejected ? 'Rejected' : ($start ? 'Start date '.$start->format('M j, Y') : null), 'bad' => $rejected],
            ['key' => 'on', 'label' => 'Service on', 'done' => (bool) $read, 'date' => $read?->trans_date ?? $start, 'note' => $read ? 'First meter read' : ($start ? 'Planned' : null)],
            ['key' => 'bill', 'label' => 'First bill', 'done' => (bool) $bill, 'date' => $bill?->billed_on ?? ($read ? $read->trans_date->copy()->addDays(30) : null), 'note' => $bill ? null : ($read ? 'About' : null)],
        ];
        $current = collect($steps)->first(fn ($s) => ! $s['done'])['key'] ?? null;
        $stuck = match (true) {
            $rejected => 'The utility rejected the order.',
            ! $credit[1] => null,   // waiting on the customer (credit check or deposit), not on the utility
            $status === 'Pending - Utility Not Answered' => 'The utility hasn\'t answered.',
            $req && ! $resp && $req->trans_date->diffInDays($today) >= $cfg['no_answer_days'] => 'No answer from the utility in '.(int) $req->trans_date->diffInDays($today).' days.',
            $resp && ! $read && $start && $start->copy()->addDays($cfg['late_read_days'])->lt($today) => 'Start date '.$start->format('M j').' passed with no first meter read.',
            default => null,
        };

        return ['kind' => $req ? self::REQUESTS[$req->trans_type] : null, 'steps' => $steps, 'current' => $current, 'start' => $start,
            'complete' => $current === null || $current === 'bill', 'stuck' => $stuck, 'waiting' => $credit[1] ? null : $credit[0], 'rejected' => $rejected, 'sent_on' => $req?->trans_date];
    }

    /** Whether the customer should see it on My Account's dashboard: still in progress, or service on within the last 45 days and no bill yet */
    public static function showCustomer(?array $o): bool
    {
        return $o && ! $o['rejected'] && ($o['current'] !== null) && ! ($o['current'] === 'bill' && ($o['steps'][4]['date'] ?? null) instanceof Carbon && $o['steps'][4]['date']->lt(today()->subDays(45)));
    }

    /** Every order not finished yet (including ones the utility rejected): [['c' => customer, 'o' => order], …] */
    public static function open(): Collection
    {
        return Customer::with(['ercotTransactions', 'plan'])->whereNull('merged_into_id')
            ->where(fn ($q) => $q->where('status', 'like', 'Pending%')->orWhere('status', 'Submitted')->orWhere('status', 'like', 'Rejected%')
                ->orWhere(fn ($w) => $w->whereHas('ercotTransactions', fn ($t) => $t->whereIn('trans_type', array_keys(self::REQUESTS)))->whereDoesntHave('ercotTransactions', fn ($t) => $t->where('trans_type', '867_04'))))
            ->get()->map(fn ($c) => ['c' => $c, 'o' => self::for($c)])->filter(fn ($r) => $r['o'] && ! $r['o']['complete'])->values();
    }

    /** For the menu badge: stuck and not rejected (counted at most every 5 minutes) */
    public static function stuckCount(): int
    {
        return (int) Cache::remember('badge.service_orders_stuck', 300, fn () => self::open()->filter(fn ($r) => $r['o']['stuck'] && ! $r['o']['rejected'])->count());
    }
}
