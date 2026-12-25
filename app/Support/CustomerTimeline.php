<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\HistoryItem;
use App\Models\SupportTicket;
use App\Models\WorkItem;
use Illuminate\Support\Collection;

/** Everything that happened on an account, newest first: notes, bills, payments, texts and emails, calls, tickets, queue items, contact changes. */
class CustomerTimeline
{
    public const TYPES = ['note' => 'Notes', 'bill' => 'Bills', 'payment' => 'Payments', 'message' => 'Texts & emails', 'call' => 'Calls',
        'ticket' => 'Tickets', 'queue' => 'Queue items', 'change' => 'Contact changes'];

    /** Customer fields whose changes count as contact changes. */
    public const CONTACT_FIELDS = ['email' => 'Email', 'phone' => 'Phone', 'phone_type' => 'Phone type', 'address' => 'Service address', 'city' => 'City', 'zip' => 'ZIP',
        'billing_street' => 'Billing street', 'billing_city' => 'Billing city', 'billing_state' => 'Billing state', 'billing_zip' => 'Billing ZIP', 'name' => 'Name', 'language' => 'Language'];

    private const PER_SOURCE = 500;

    /** Rows: type, id, at, title, detail, url (inside Corral, or null), who */
    public static function for(Customer $c, ?string $type = null): Collection
    {
        $rows = collect();
        $want = fn ($t) => ! $type || $type === $t;

        if ($want('note')) {
            foreach ($c->notes()->latest('id')->take(self::PER_SOURCE)->get() as $n) {
                $rows->push(['type' => 'note', 'id' => $n->id, 'at' => $n->created_at, 'title' => $n->action ?: ($n->category ?: 'Note'), 'detail' => $n->body, 'url' => null, 'who' => $n->author]);
            }
        }
        if ($want('bill')) {
            foreach ($c->bills()->latest('billed_on')->take(self::PER_SOURCE)->get() as $b) {
                $rows->push(['type' => 'bill', 'id' => $b->id, 'at' => $b->billed_on, 'title' => 'Bill $'.number_format((float) $b->amount, 2),
                    'detail' => number_format($b->kwh).' kWh'.($b->due_on ? ', due '.$b->due_on->format('n/j/Y') : '').($b->paid_on ? ', paid '.$b->paid_on->format('n/j/Y') : ''),
                    'url' => route('corral.customers.bill-why', [$c, $b]), 'who' => null]);
            }
        }
        if ($want('payment')) {
            foreach ($c->payments()->latest('id')->take(self::PER_SOURCE)->get() as $p) {
                $rows->push(['type' => 'payment', 'id' => $p->id, 'at' => $p->created_at, 'title' => 'Payment $'.number_format((float) $p->amount, 2).' · '.$p->status,
                    'detail' => $p->method.' via '.$p->source.($p->reversed_at ? ', reversed '.$p->reversed_at->format('n/j/Y') : ''), 'url' => null, 'who' => null]);
            }
        }
        if ($want('message')) {
            foreach ($c->contactLogs()->with('user')->latest('id')->take(self::PER_SOURCE)->get() as $m) {
                $rows->push(['type' => 'message', 'id' => $m->id, 'at' => $m->created_at, 'title' => ($m->channel === 'SMS' ? 'Text' : 'Email').': '.$m->template.' · '.$m->status,
                    'detail' => (string) $m->body, 'url' => null, 'who' => $m->user?->name ?? 'System']);
            }
        }
        if ($want('call')) {
            foreach ($c->phonecalls()->with('user')->latest('started_at')->take(self::PER_SOURCE)->get() as $call) {
                $rows->push(['type' => 'call', 'id' => $call->id, 'at' => $call->started_at, 'title' => ucfirst($call->direction).' call · '.gmdate('i:s', (int) $call->duration_sec),
                    'detail' => $call->phone, 'url' => route('corral.calls.transcript', $call), 'who' => $call->user?->name]);
            }
        }
        if ($want('ticket')) {
            foreach (SupportTicket::where('customer_id', $c->id)->latest('id')->take(self::PER_SOURCE)->get() as $t) {
                $rows->push(['type' => 'ticket', 'id' => $t->id, 'at' => $t->created_at, 'title' => 'Ticket: '.$t->subject, 'detail' => 'Status: '.$t->status, 'url' => null, 'who' => $t->name]);
            }
        }
        if ($want('queue')) {
            foreach (WorkItem::where('customer_id', $c->id)->with('resolver')->latest('id')->take(self::PER_SOURCE)->get() as $w) {
                $rows->push(['type' => 'queue', 'id' => $w->id, 'at' => $w->created_at, 'title' => (config('admin.queues.'.$w->queue)[0] ?? $w->queue).($w->resolved_at ? ' · fixed' : ' · open'),
                    'detail' => (string) $w->summary, 'url' => route('corral.queues.show', $w->queue), 'who' => $w->resolver?->name]);
            }
        }
        if ($want('change')) {
            foreach (self::contactChanges($c) as $ch) {
                $rows->push(['type' => 'change', 'id' => $ch['id'], 'at' => $ch['at'], 'title' => $ch['label'].' changed', 'detail' => ($ch['old'] ?: '(blank)').' → '.($ch['new'] ?: '(blank)'), 'url' => null, 'who' => $ch['who']]);
            }
        }

        return $rows->filter(fn ($r) => $r['at'])->sortByDesc(fn ($r) => $r['at']->timestamp)->values();
    }

    /** Email, phone, address and name changes on the account, from the change history: who, when, old and new. */
    public static function contactChanges(Customer $c): Collection
    {
        $fields = self::CONTACT_FIELDS;

        return HistoryItem::where('customer_id', $c->id)->where('model', 'TicketCustomer_model')->where('action', 'updated')->with('user')
            ->latest('id')->take(self::PER_SOURCE)->get()
            ->flatMap(fn ($h) => collect($h->changes ?? [])->only(array_keys($fields))->map(fn ($v, $f) => [
                'id' => $h->id, 'at' => $h->created_at, 'field' => $f, 'label' => $fields[$f], 'old' => $v[0] ?? null, 'new' => $v[1] ?? null,
                'who' => $h->user?->name ?? ($h->ip ? 'Customer (My Account)' : 'System'),
            ])->values());
    }
}
