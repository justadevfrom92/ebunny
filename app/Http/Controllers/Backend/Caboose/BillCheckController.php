<?php

namespace App\Http\Controllers\Backend\Caboose;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\BillCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Caboose → Bill Check: before a bill run goes out, look over a sample of its bills. Mark each OK or a problem;
 * then release the run, or hold it (held bills don't show in My Account and can't be resent until released).
 */
class BillCheckController extends Controller
{
    public function index(Request $request): View
    {
        $runs = Bill::selectRaw('date(billed_on) as day, count(*) n, sum(amount) total')->groupBy('day')->orderByDesc('day')->limit(10)->get();
        $checks = BillCheck::whereDate('billed_on', '>=', (string) $runs->min('day'))->get()->keyBy(fn ($c) => $c->billed_on->toDateString());
        $open = $request->filled('day') ? BillCheck::whereDate('billed_on', $request->query('day'))->first() : null;
        $open ??= BillCheck::where('status', 'checking')->latest('billed_on')->first();

        return view('backend.caboose.bill-check', ['runs' => $runs, 'checks' => $checks, 'open' => $open, 'bills' => $open?->bills() ?? collect()]);
    }

    public function start(Request $request): RedirectResponse
    {
        $d = $request->validate(['day' => ['required', 'date']]);
        abort_unless(Bill::whereDate('billed_on', $d['day'])->exists(), 422, 'No bills are dated that day.');
        $check = BillCheck::start(date('Y-m-d', strtotime($d['day'])));

        return redirect()->route('caboose.bill-check', ['day' => $check->billed_on->toDateString()])->with('status', 'Check started: '.count($check->sample).' bills picked from the '.$check->billed_on->format('n/j/Y').' run.');
    }

    public function mark(Request $request, BillCheck $check, Bill $bill): RedirectResponse
    {
        abort_unless(in_array($bill->id, $check->sample ?? [], true) && $check->status !== 'released', 404);
        $d = $request->validate(['ok' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:300', 'required_if:ok,0']], ['note.required_if' => 'Say what\'s wrong with the bill.']);
        $marks = $check->marks ?? [];
        $marks[$bill->id] = ['ok' => (bool) $d['ok'], 'note' => $d['note'] ?? null, 'by' => $request->user()->name, 'at' => now()->toDateTimeString()];
        $check->update(['marks' => $marks]);

        return redirect()->route('caboose.bill-check', ['day' => $check->billed_on->toDateString()])->with('status', 'Bill '.($bill->invoice ?: $bill->reference).' marked '.($d['ok'] ? 'OK' : 'a problem').'.');
    }

    public function decide(Request $request, BillCheck $check): RedirectResponse
    {
        $d = $request->validate(['do' => ['required', Rule::in(['released', 'held'])], 'note' => ['nullable', 'string', 'max:500', 'required_if:do,held']], ['note.required_if' => 'Say why the run is held.']);
        [$looked] = $check->tally();
        if ($d['do'] === 'released' && $looked < count($check->sample ?? [])) {
            return back()->withErrors(['do' => 'Look over every sample bill before releasing the run ('.$looked.' of '.count($check->sample).' done).']);
        }
        $bills = Bill::whereDate('billed_on', $check->billed_on);
        $d['do'] === 'held' ? $bills->whereNull('held_at')->update(['held_at' => now()]) : $bills->update(['held_at' => null]);
        $check->update(['status' => $d['do'], 'decided_by' => $request->user()->id, 'decided_at' => now(), 'note' => $d['note'] ?? $check->note]);

        return redirect()->route('caboose.bill-check', ['day' => $check->billed_on->toDateString()])
            ->with('status', 'The '.$check->billed_on->format('n/j/Y').' bill run is '.($d['do'] === 'held' ? 'held: customers don\'t see these bills until it\'s released.' : 'released.'));
    }
}
