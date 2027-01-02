<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\Callback;
use App\Support\CallbackFixed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Corral → Call Backs: calls customers booked in My Account (or staff booked for them), soonest first. */
class CallbackController extends Controller
{
    public const SHOW = ['all' => 'All waiting', 'mine' => 'Taken by me', 'unclaimed' => 'Nobody\'s taken', 'overdue' => 'Overdue', 'speak' => 'In my languages'];

    public function index(Request $request): View
    {
        $show = array_key_exists((string) $request->query('show'), self::SHOW) ? $request->query('show') : 'all';
        $q = Callback::with(['customer', 'user', 'claimer'])->open()->orderBy('call_at');
        match ($show) {
            'mine' => $q->where('claimed_by', $request->user()->id),
            'unclaimed' => $q->whereNull('claimed_by'),
            'overdue' => $q->overdue(),
            'speak' => $q->whereHas('customer', fn ($c) => $c->whereIn('language', $request->user()->languages ?: ['English'])),
            default => null,
        };

        return view('backend.corral.callbacks', [
            'show' => $show, 'overdueCount' => Callback::overdue()->count(),
            'open' => $q->paginate(10, ['*'], 'open')->withQueryString(),
            'closed' => Callback::with(['customer', 'doneBy'])->where('status', '!=', 'open')->latest('done_at')->latest('id')->paginate(10, ['*'], 'closed'),
        ]);
    }

    /** Take a call back (or let it go): it shows as yours and you're the one told if it runs late */
    public function claim(Request $request, Callback $callback): RedirectResponse
    {
        abort_unless($callback->status === 'open', 404);
        $mine = $callback->claimed_by === $request->user()->id;
        abort_if($callback->claimed_by && ! $mine && ! $request->user()->isLead(), 403, 'Someone else took this one.');
        $callback->update($mine ? ['claimed_by' => null, 'claimed_at' => null] : ['claimed_by' => $request->user()->id, 'claimed_at' => now(), 'overdue_alerted_at' => null]);

        return back()->with('status', 'Call back #'.$callback->id.($mine ? ' let go.' : ' is yours.'));
    }

    public function update(Request $request, Callback $callback): RedirectResponse
    {
        abort_unless($callback->status === 'open', 404);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Callback::OUTCOMES))], 'outcome' => ['nullable', 'string', 'max:500']]);
        $callback->update($data + ['done_by' => $request->user()->id, 'done_at' => now()]);
        $callback->customer?->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Contact', 'action' => 'Call Back',
            'priority' => 'Low', 'body' => 'Call back #'.$callback->id.' ('.$callback->reason.', '.$callback->whenLabel().'): '.Callback::OUTCOMES[$data['status']].'.'.($data['outcome'] ? ' '.$data['outcome'] : '')]);

        $asked = $data['status'] === 'done' ? CallbackFixed::ask($callback->fresh()) : null;

        return back()->with('status', 'Call back #'.$callback->id.': '.Callback::OUTCOMES[$data['status']].'.'.($asked ? ' "Was this fixed?" text: '.$asked : ''));
    }
}
