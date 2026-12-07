<?php

namespace App\Http\Controllers\Backend\Sheriff;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Support\History;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Sheriff → Holidays: routine texts wait on these days, and bills due on them are due the next business day. */
class HolidayController extends Controller
{
    public function index(): View
    {
        return view('backend.sheriff.holidays', [
            'upcoming' => Holiday::whereDate('date', '>=', today())->orderBy('date')->paginate(10, ['*'], 'upcoming'),
            'past' => Holiday::whereDate('date', '<', today())->orderByDesc('date')->paginate(10, ['*'], 'past'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', fn ($a, $v, $fail) => Holiday::whereDate('date', $v)->exists() ? $fail('That day is already on the list.') : null],
            'name' => ['required', 'string', 'max:80'],
        ]);
        $h = Holiday::create($data + ['hold_texts' => $request->boolean('hold_texts'), 'move_due_dates' => $request->boolean('move_due_dates')]);
        History::record(['model' => 'Holiday_model', 'group' => 'Admin Changes', 'record_id' => $h->id, 'action' => 'created', 'summary' => 'Holiday added: '.$h->name.' '.$h->date->format('n/j/Y')]);

        return redirect()->route('sheriff.holidays')->with('status', $h->name.' ('.$h->date->format('n/j/Y').') added.');
    }

    public function update(Request $request, Holiday $holiday): RedirectResponse
    {
        $holiday->update(['hold_texts' => $request->boolean('hold_texts'), 'move_due_dates' => $request->boolean('move_due_dates')]);
        History::record(['model' => 'Holiday_model', 'group' => 'Admin Changes', 'record_id' => $holiday->id, 'action' => 'updated', 'summary' => 'Holiday changed: '.$holiday->name]);

        return back()->with('status', $holiday->name.' saved.');
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();
        History::record(['model' => 'Holiday_model', 'group' => 'Admin Changes', 'record_id' => $holiday->id, 'action' => 'deleted', 'summary' => 'Holiday removed: '.$holiday->name]);

        return back()->with('status', $holiday->name.' removed.');
    }
}
