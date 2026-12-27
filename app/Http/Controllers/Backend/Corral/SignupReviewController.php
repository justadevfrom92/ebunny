<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\CustomerFlag;
use App\Models\SignupReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Corral → Sign-up Review: sign-ups held because they share a card, phone or device with other recent sign-ups. */
class SignupReviewController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['status' => ['nullable', Rule::in(array_keys(SignupReview::STATUSES))]]);
        $status = $request->query('status', 'open');

        return view('backend.corral.signup-reviews', ['status' => $status,
            'reviews' => SignupReview::with(['customer', 'reviewer'])->where('status', $status)->latest('id')->paginate(10)->withQueryString(),
            'counts' => SignupReview::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status')]);
    }

    /** OK to send, or don't send (adds the Fraudulent Order flag). Leads only. */
    public function decide(Request $request, SignupReview $review): RedirectResponse
    {
        abort_unless($request->user()->isLead(), 403);
        abort_unless($review->status === 'open', 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['cleared', 'stopped'])], 'note' => ['required', 'string', 'max:300']]);
        $review->update(['status' => $data['decision'], 'note' => $data['note'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        $c = $review->customer;
        if ($data['decision'] === 'stopped') {
            CustomerFlag::create(['customer_id' => $c->id, 'flag' => 'Fraudulent Order', 'user_id' => $request->user()->id, 'author' => $request->user()->name]);
        }
        $c->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Enrollment', 'priority' => 'High',
            'body' => 'Sign-up review: '.SignupReview::STATUSES[$data['decision']][0].'. '.$data['note']]);

        return back()->with('status', 'Sign-up '.$c->account.': '.SignupReview::STATUSES[$data['decision']][0].'.');
    }
}
