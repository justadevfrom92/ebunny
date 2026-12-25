<?php

namespace App\Support;

use App\Models\LeadApproval;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Every change to an account's money made by a staff member, from the records that already keep who did it:
 * credits and debits added, approved or denied; refunds asked for, decided and paid; payments reversed; Lead
 * approvals. Each row: [at, user_id, what, customer, amount, detail].
 */
class MoneyAudit
{
    public const KINDS = ['ledger' => 'Credit / debit added', 'decision' => 'Credit / debit approved or denied', 'refund' => 'Refund', 'reversal' => 'Payment reversed', 'approval' => 'Lead approval'];

    public static function rows(Carbon $from, Carbon $to, ?int $staff = null, ?string $kind = null): Collection
    {
        $b = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
        $rows = collect();
        $want = fn ($k) => ! $kind || $kind === $k;
        if ($want('ledger')) {
            LedgerEntry::with('customer')->whereNotNull('user_id')->whereBetween('created_at', $b)->when($staff, fn ($q) => $q->where('user_id', $staff))->get()
                ->each(fn ($e) => $rows->push(['at' => $e->created_at, 'user_id' => $e->user_id, 'kind' => 'ledger', 'what' => ucfirst($e->kind).' added', 'customer' => $e->customer,
                    'amount' => ($e->kind === 'credit' ? -1 : 1) * (float) $e->amount, 'detail' => $e->description.' ('.$e->status.')', 'ref' => 'Ledger #'.$e->id]));
        }
        if ($want('decision')) {
            LedgerEntry::with('customer')->whereNotNull('decided_by')->whereBetween('decided_at', $b)->when($staff, fn ($q) => $q->where('decided_by', $staff))->get()
                ->each(fn ($e) => $rows->push(['at' => $e->decided_at, 'user_id' => $e->decided_by, 'kind' => 'decision', 'what' => ucfirst($e->kind).' '.($e->status === 'applied' ? 'approved' : $e->status), 'customer' => $e->customer,
                    'amount' => ($e->kind === 'credit' ? -1 : 1) * (float) $e->amount, 'detail' => $e->description.($e->decision_note ? ' · '.$e->decision_note : ''), 'ref' => 'Ledger #'.$e->id]));
        }
        if ($want('refund')) {
            Refund::with('customer')->where(fn ($q) => $q->whereBetween('created_at', $b)->orWhereBetween('decided_at', $b))->get()->each(function ($r) use ($rows, $b, $staff) {
                if ($r->requested_by && $r->created_at->between(...$b) && (! $staff || $staff === $r->requested_by)) {
                    $rows->push(['at' => $r->created_at, 'user_id' => $r->requested_by, 'kind' => 'refund', 'what' => 'Refund requested', 'customer' => $r->customer, 'amount' => (float) $r->amount, 'detail' => ucfirst((string) $r->kind).' · '.$r->reason, 'ref' => 'Refund #'.$r->id]);
                }
                if ($r->decided_by && $r->decided_at?->between(...$b) && (! $staff || $staff === $r->decided_by)) {
                    $rows->push(['at' => $r->decided_at, 'user_id' => $r->decided_by, 'kind' => 'refund', 'what' => 'Refund '.$r->status, 'customer' => $r->customer, 'amount' => (float) $r->amount, 'detail' => trim(($r->method ?? '').' '.($r->decision_note ?? '')), 'ref' => 'Refund #'.$r->id]);
                }
            });
        }
        if ($want('reversal')) {
            Payment::with('customer')->whereNotNull('reversed_by')->whereBetween('reversed_at', $b)->when($staff, fn ($q) => $q->where('reversed_by', $staff))->get()
                ->each(fn ($p) => $rows->push(['at' => $p->reversed_at, 'user_id' => $p->reversed_by, 'kind' => 'reversal', 'what' => 'Payment reversed', 'customer' => $p->customer, 'amount' => (float) $p->amount, 'detail' => $p->method.' · '.$p->reference, 'ref' => 'Payment #'.$p->id]));
        }
        if ($want('approval')) {
            LeadApproval::with('customer')->whereNotNull('decided_by')->whereBetween('decided_at', $b)->when($staff, fn ($q) => $q->where('decided_by', $staff))->get()
                ->each(fn ($a) => $rows->push(['at' => $a->decided_at, 'user_id' => $a->decided_by, 'kind' => 'approval', 'what' => 'Lead '.$a->status.': '.$a->label(), 'customer' => $a->customer,
                    'amount' => isset($a->input['amount']) ? (float) $a->input['amount'] : null, 'detail' => (string) $a->details(), 'ref' => 'Approval #'.$a->id]));
        }
        $users = User::whereIn('id', $rows->pluck('user_id')->unique())->pluck('name', 'id');

        return $rows->map(fn ($r) => $r + ['staff' => $users[$r['user_id']] ?? 'Former staff'])->sortByDesc(fn ($r) => Carbon::parse($r['at'])->timestamp)->values();
    }
}
