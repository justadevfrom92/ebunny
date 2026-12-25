<?php

namespace App\Http\Controllers\Backend\Caboose;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\DisconnectHold;
use App\Models\PaperlessChange;
use App\Support\PaperlessCredits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Caboose → Disconnect Holds: days with no disconnect notices or disconnections (extreme heat or cold, storms,
 * emergencies), everywhere or for some ZIPs. Plain payment reminders still go out. And Caboose → Paperless Sign-Ups.
 */
class DisconnectHoldController extends Controller
{
    public function index(): View
    {
        $holds = DisconnectHold::with('creator')->orderByRaw('ends_on < ? asc', [today()->toDateString()])->orderBy('starts_on')->paginate(10);

        return view('backend.caboose.holds.index', ['holds' => $holds, 'current' => DisconnectHold::whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today())->count()]);
    }

    public function create(): View
    {
        return view('backend.caboose.holds.form', ['h' => new DisconnectHold(['starts_on' => today(), 'ends_on' => today()->addDays(2)])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $h = DisconnectHold::create($this->data($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('caboose.holds')->with('status', 'Disconnect hold #'.$h->id.' saved.');
    }

    public function edit(DisconnectHold $hold): View
    {
        return view('backend.caboose.holds.form', ['h' => $hold]);
    }

    public function update(Request $request, DisconnectHold $hold): RedirectResponse
    {
        $hold->update($this->data($request));

        return redirect()->route('caboose.holds')->with('status', 'Disconnect hold #'.$hold->id.' saved.');
    }

    public function destroy(DisconnectHold $hold): RedirectResponse
    {
        $hold->delete();

        return redirect()->route('caboose.holds')->with('status', 'Disconnect hold removed.');
    }

    private function data(Request $request): array
    {
        $in = $request->validate(['starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on'], 'reason' => ['required', 'string', 'max:200'],
            'zips' => ['nullable', 'string', 'max:1000', 'regex:/^[\d,\s]*$/']], ['zips.regex' => 'ZIPs are numbers separated by commas or spaces.', 'ends_on.after_or_equal' => 'The last day can\'t be before the first day.']);
        $in['zips'] = implode(', ', array_filter(preg_split('/[\s,]+/', (string) ($in['zips'] ?? '')))) ?: null;

        return $in;
    }

    public function paperless(): View
    {
        $months = PaperlessCredits::months();
        $c = Customer::query();

        $recent = PaperlessChange::with('customer')->latest('created_at')->latest('id')->paginate(10);

        return view('backend.caboose.paperless', ['months' => $months, 'recent' => $recent, 'on' => (clone $c)->where('paperless', true)->count(), 'all' => $c->count()]);
    }
}
