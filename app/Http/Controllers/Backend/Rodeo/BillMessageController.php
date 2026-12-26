<?php

namespace App\Http\Controllers\Backend\Rodeo;

use App\Http\Controllers\Controller;
use App\Models\BillMessage;
use App\Models\Plan;
use App\Support\History;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Rodeo → Bill Messages: a one-line message on bills dated in a date range, for chosen ZIPs and plans (or everyone). */
class BillMessageController extends Controller
{
    public function index(Request $request): View
    {
        return view('backend.rodeo.customers.bill-messages', ['items' => BillMessage::with('user')->orderByDesc('starts_on')->orderByDesc('id')->paginate(10),
            'plans' => Plan::orderBy('name')->get(['id', 'name']), 'edit' => $request->filled('edit') ? BillMessage::find($request->integer('edit')) : null]);
    }

    public function store(Request $request, ?BillMessage $message = null): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:120'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on', 'before:+1 year'],
            'zips' => ['nullable', 'string', 'max:1000'],
            'plan_ids' => ['nullable', 'array'], 'plan_ids.*' => ['integer', 'exists:plans,id'],
        ], ['ends_on.after_or_equal' => 'The end date can\'t be before the start date.', 'body.max' => 'Keep it to 120 characters so it fits on one line of the bill.']);
        $zips = array_values(array_unique(array_filter(preg_split('/[\s,]+/', (string) ($data['zips'] ?? '')))));
        if ($bad = array_filter($zips, fn ($z) => ! preg_match('/^\d{5}$/', $z))) {
            return back()->withInput()->withErrors(['zips' => 'These aren\'t 5-digit ZIP codes: '.implode(', ', $bad).'.']);
        }
        $data['zips'] = $zips ?: null;
        $data['plan_ids'] = array_map('intval', $data['plan_ids'] ?? []) ?: null;
        $data['active'] = $request->boolean('active', true);
        if ($message?->exists) {
            $message->update($data);
        } else {
            $message = BillMessage::create($data + ['user_id' => $request->user()->id]);
        }
        History::record(['model' => 'BillMessage_model', 'group' => 'Admin Changes', 'record_id' => $message->id, 'action' => $message->wasRecentlyCreated ? 'created' : 'updated', 'summary' => 'Bill message "'.$message->title.'"']);

        return redirect()->route('rodeo.bill-messages')->with('status', 'Bill message #'.$message->id.' saved: on bills dated '.$message->starts_on->format('n/j/Y').' to '.$message->ends_on->format('n/j/Y').' for '.number_format($message->reach()).' customers.');
    }

    public function destroy(BillMessage $message): RedirectResponse
    {
        $message->delete();

        return redirect()->route('rodeo.bill-messages')->with('status', 'Bill message removed.');
    }
}
