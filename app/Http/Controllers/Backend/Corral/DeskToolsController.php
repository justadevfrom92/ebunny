<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\NoteTemplate;
use App\Models\Phonecall;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Corral → Call Reasons (why customers call, week by week) and Saved Notes (note text staff reuse). */
class DeskToolsController extends Controller
{
    public function callReasons(Request $request): View
    {
        $weeks = in_array((int) $request->query('weeks'), [4, 8, 12], true) ? (int) $request->query('weeks') : 8;
        $starts = collect(range($weeks - 1, 0))->map(fn ($i) => today()->startOfWeek()->subWeeks($i));
        $rows = Phonecall::whereNotNull('disposition')->where('started_at', '>=', $starts->first())
            ->get(['disposition', 'started_at'])->groupBy('disposition')
            ->map(fn ($calls) => $starts->mapWithKeys(fn (Carbon $w) => [$w->toDateString() => $calls->filter(fn ($c) => $c->started_at->betweenIncluded($w, $w->copy()->endOfWeek()))->count()]))
            ->sortByDesc(fn ($byWeek) => $byWeek->sum());
        $thisWeek = $rows->map(fn ($w) => $w->last())->filter()->sortDesc();
        $lastWeek = $rows->map(fn ($w) => $w->count() > 1 ? $w->slice(-2, 1)->first() : 0);

        return view('backend.corral.call-reasons', ['weeks' => $weeks, 'starts' => $starts, 'rows' => $rows, 'thisWeek' => $thisWeek, 'lastWeek' => $lastWeek,
            'missing' => Phonecall::whereNull('disposition')->where('started_at', '>=', $starts->first())->count()]);
    }

    public function notes(Request $request): View
    {
        $me = $request->user();

        return view('backend.corral.saved-notes.index', ['notes' => NoteTemplate::availableTo($me)->with('user')->orderBy('name')->paginate(10)->withQueryString()]);
    }

    public function create(): View
    {
        return view('backend.corral.saved-notes.form', ['n' => new NoteTemplate(['shared' => true])]);
    }

    public function edit(Request $request, NoteTemplate $note): View
    {
        abort_unless($note->editableBy($request->user()), 403, 'Only the person who wrote it or a Lead can change this saved note.');

        return view('backend.corral.saved-notes.form', ['n' => $note]);
    }

    public function store(Request $request): RedirectResponse
    {
        $note = NoteTemplate::create($this->data($request) + ['user_id' => $request->user()->id]);

        return redirect()->route('corral.saved-notes')->with('status', 'Saved note "'.$note->name.'" added.');
    }

    public function update(Request $request, NoteTemplate $note): RedirectResponse
    {
        abort_unless($note->editableBy($request->user()), 403);
        $note->update($this->data($request));

        return redirect()->route('corral.saved-notes')->with('status', 'Saved note "'.$note->name.'" updated.');
    }

    public function destroy(Request $request, NoteTemplate $note): RedirectResponse
    {
        abort_unless($note->editableBy($request->user()), 403);
        $note->delete();

        return redirect()->route('corral.saved-notes')->with('status', 'Saved note removed.');
    }

    /** The text with this account's details filled in, for the account page's "Use a saved note" picker */
    public function fill(Request $request, NoteTemplate $note, Customer $customer): array
    {
        abort_unless($note->visibleTo($request->user()), 404);
        $note->increment('uses');

        return ['category' => $note->category, 'action' => $note->action, 'body' => $note->fillFor($customer, $request->user())];
    }

    private function data(Request $request): array
    {
        $cats = config('corral.note_categories');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'category' => ['nullable', Rule::in(array_keys($cats))],
            'action' => ['nullable', 'string', Rule::in($cats[$request->input('category')] ?? [])],
            'body' => ['required', 'string', 'max:5000'],
            'shared' => ['nullable', 'boolean'],
        ]);

        return ['shared' => $request->boolean('shared')] + $data;
    }
}
