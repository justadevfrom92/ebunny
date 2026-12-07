<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\Callback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Corral → Call Backs: calls customers booked in My Account (or staff booked for them), soonest first. */
class CallbackController extends Controller
{
    public function index(): View
    {
        return view('backend.corral.callbacks', [
            'open' => Callback::with(['customer', 'user'])->open()->orderBy('call_at')->paginate(10, ['*'], 'open'),
            'closed' => Callback::with(['customer', 'doneBy'])->where('status', '!=', 'open')->latest('done_at')->latest('id')->paginate(10, ['*'], 'closed'),
        ]);
    }

    public function update(Request $request, Callback $callback): RedirectResponse
    {
        abort_unless($callback->status === 'open', 404);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Callback::OUTCOMES))], 'outcome' => ['nullable', 'string', 'max:500']]);
        $callback->update($data + ['done_by' => $request->user()->id, 'done_at' => now()]);
        $callback->customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Contact', 'action' => 'Call Back',
            'priority' => 'Low', 'body' => 'Call back #'.$callback->id.' ('.$callback->reason.', '.$callback->whenLabel().'): '.Callback::OUTCOMES[$data['status']].'.'.($data['outcome'] ? ' '.$data['outcome'] : '')]);

        return back()->with('status', 'Call back #'.$callback->id.': '.Callback::OUTCOMES[$data['status']].'.');
    }
}
