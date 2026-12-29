<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\Phonecall;
use App\Support\MissedCalls;
use App\Support\WrapUp;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Corral → Missed Calls and Wrap-up Time */
class CallFloorController extends Controller
{
    public function missed(): View
    {
        MissedCalls::queue();   // anything the phone system just sent becomes a call back

        return view('backend.corral.missed-calls', [
            'rows' => Phonecall::with(['customer', 'callback'])->where('disposition', MissedCalls::DISPOSITION)->orderByDesc('started_at')->paginate(10),
            'today' => Phonecall::where('disposition', MissedCalls::DISPOSITION)->where('started_at', '>=', today())->count(),
            'week' => Phonecall::where('disposition', MissedCalls::DISPOSITION)->where('started_at', '>=', now()->subDays(7))->count(),
            'hookSet' => (string) config('services.phone_hook.token') !== '',
        ]);
    }

    public function wrapUp(Request $request): View
    {
        abort_unless($request->user()->isLead() || $request->user()->can('configure'), 403, 'Wrap-up Time is for Leads.');
        $days = (int) ($request->validate(['days' => ['nullable', Rule::in([7, 30, 90])]])['days'] ?? 30);
        $staff = WrapUp::byStaff($days);
        $all = WrapUp::calls($days);

        return view('backend.corral.wrap-up', ['days' => $days, 'staff' => $staff,
            'avg' => (int) round($all->pluck('seconds')->filter(fn ($s) => $s !== null)->avg() ?? 0),
            'longest' => $all->filter(fn ($r) => $r['seconds'] !== null)->sortByDesc('seconds')->take(10)->values(),
            'noNote' => $all->whereNull('seconds')->count(), 'total' => $all->count()]);
    }
}
