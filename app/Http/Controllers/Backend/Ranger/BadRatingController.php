<?php

namespace App\Http\Controllers\Backend\Ranger;

use App\Http\Controllers\Controller;
use App\Models\RatingFollowup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Ranger → Bad Ratings: every ticket a customer rated bad, until a Lead has followed up */
class BadRatingController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(['open', 'done'])]])['status'] ?? 'open';
        $counts = RatingFollowup::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');

        return view('backend.ranger.bad-ratings', ['rows' => RatingFollowup::with(['ticket.assignee', 'ticket.customer', 'user'])->where('status', $status)
            ->orderBy($status === 'open' ? 'created_at' : 'done_at', $status === 'open' ? 'asc' : 'desc')->paginate(10)->withQueryString(), 'status' => $status, 'counts' => $counts,
            'canAct' => $request->user()->isLead()]);
    }

    public function resolve(Request $request, RatingFollowup $followup): RedirectResponse
    {
        abort_unless($request->user()->isLead(), 403, 'Leads follow up on bad ratings.');
        abort_unless($followup->status === 'open', 422, 'This one is already done.');
        $d = $request->validate(['outcome' => ['required', Rule::in(array_keys(RatingFollowup::OUTCOMES))], 'note' => ['required', 'string', 'max:1000']]);
        $followup->update($d + ['status' => 'done', 'user_id' => $request->user()->id, 'done_at' => now()]);
        $followup->ticket->addNote('Bad rating follow-up: '.RatingFollowup::OUTCOMES[$d['outcome']].'. '.$d['note'], $request->user(), 'Medium', 'Ticket', 'Follow-up');

        return back()->with('status', 'Follow-up #'.$followup->id.' done.');
    }
}
