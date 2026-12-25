<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\BillDispute;
use App\Models\LedgerEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Corral → Bill Disputes: opened from an account (Billing - Open Bill Dispute), looked into by the deadline, then credited or denied */
class DisputeController extends Controller
{
    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ['open', 'credited', 'denied', 'all'], true) ? $request->query('status') : 'open';
        $q = BillDispute::with(['customer', 'bill', 'opener'])->when($status !== 'all', fn ($q) => $q->where('status', $status));
        $disputes = $q->orderByRaw("status = 'open' desc")->orderBy('due_by')->latest('id')->paginate(10)->withQueryString();
        $open = BillDispute::where('status', 'open');

        return view('backend.corral.disputes.index', ['disputes' => $disputes, 'status' => $status, 'counts' => [
            'open' => (clone $open)->count(), 'late' => (clone $open)->where('due_by', '<', today())->count(),
            'week' => (clone $open)->whereBetween('due_by', [today(), today()->addDays(7)])->count(),
            'credited' => BillDispute::where('status', 'credited')->where('resolved_at', '>=', now()->subDays(30))->sum('credit_amount')]]);
    }

    public function show(BillDispute $dispute): View
    {
        return view('backend.corral.disputes.show', ['d' => $dispute->load(['customer', 'bill', 'opener', 'resolver'])]);
    }

    /** Settle it: a credit (pending, approved in Caboose like any credit; over the person's limit it goes to a Lead) or denied */
    public function resolve(Request $request, BillDispute $dispute): RedirectResponse
    {
        abort_unless($dispute->status === 'open', 404);
        $in = $request->validate(['outcome' => ['required', 'in:credited,denied'], 'credit_amount' => ['required_if:outcome,credited', 'nullable', 'numeric', 'min:0.01', 'max:'.$dispute->amount],
            'resolution' => ['required', 'string', 'max:2000']], ['credit_amount.required_if' => 'Enter the credit amount.', 'credit_amount.max' => 'The credit can\'t be more than the $'.number_format($dispute->amount, 2).' in question.']);
        $u = $request->user();
        $limit = $u->role && $u->role->credit_limit !== null ? (float) $u->role->credit_limit : (float) config('corral.lead_approval_over');
        if ($in['outcome'] === 'credited' && ! $u->isLead() && $limit > 0 && (float) $in['credit_amount'] > $limit) {
            return back()->withInput()->withErrors(['credit_amount' => 'Over your $'.number_format($limit, 2).' limit: ask a Lead to settle this one.']);
        }
        DB::transaction(function () use ($dispute, $in, $u) {
            $c = $dispute->customer;
            if ($in['outcome'] === 'credited') {
                LedgerEntry::create(['customer_id' => $c->id, 'kind' => 'credit', 'amount' => $in['credit_amount'], 'description' => 'Bill dispute #'.$dispute->id.' credit', 'user_id' => $u->id, 'bill_id' => $dispute->bill_id]);
            }
            $dispute->update(['status' => $in['outcome'], 'resolution' => $in['resolution'], 'credit_amount' => $in['outcome'] === 'credited' ? $in['credit_amount'] : null, 'resolved_at' => now(), 'resolved_by' => $u->id]);
            $c->notes()->create(['user_id' => $u->id, 'author' => $u->name, 'category' => 'Billing', 'action' => 'Billing Dispute', 'priority' => 'Normal',
                'body' => 'Bill dispute #'.$dispute->id.' '.($in['outcome'] === 'credited' ? 'credited $'.number_format($in['credit_amount'], 2).' (pending)' : 'denied').': '.$in['resolution']]);
        });

        return redirect()->route('corral.disputes.show', $dispute)->with('status', 'Dispute #'.$dispute->id.' '.($in['outcome'] === 'credited' ? 'credited.' : 'denied.'));
    }
}
