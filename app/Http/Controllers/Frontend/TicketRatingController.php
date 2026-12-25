<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The page the "How did we do?" text links to: rate a solved ticket good or bad, with an optional comment. No sign-in; the link is signed. */
class TicketRatingController extends Controller
{
    public function show(Request $request, SupportTicket $ticket): View
    {
        return view('frontend.ticket-rate', ['t' => $ticket, 'pick' => in_array($request->query('r'), ['good', 'bad'], true) ? $request->query('r') : null]);
    }

    public function store(Request $request, SupportTicket $ticket): RedirectResponse
    {
        if ($ticket->rating) {
            return back();
        }
        $data = $request->validate(['rating' => ['required', 'in:good,bad'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $ticket->update(['rating' => $data['rating'], 'rating_comment' => $data['comment'] ?? null, 'rated_at' => now()]);
        $ticket->post('system', 'The customer rated this '.($data['rating'] === 'good' ? '👍 good' : '👎 bad').' from the rating link.');

        return back()->with('thanks', true);
    }
}
