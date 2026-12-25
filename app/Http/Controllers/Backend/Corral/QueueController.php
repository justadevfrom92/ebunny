<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Exception queues. Queue names and descriptions are in config/admin.php. */
class QueueController extends Controller
{
    public function index(): View
    {
        $counts = WorkItem::open()->selectRaw('queue, count(*) as n')->groupBy('queue')->pluck('n', 'queue');
        $mine = WorkItem::open()->where('assigned_to', auth()->id())->selectRaw('queue, count(*) as n')->groupBy('queue')->pluck('n', 'queue');

        return view('backend.corral.queues', ['queues' => config('admin.queues'), 'counts' => $counts, 'mine' => $mine,
            'history' => WorkItem::whereNotNull('resolved_at')->with(['customer', 'resolver'])->latest('resolved_at')->paginate(25)->withQueryString()]);
    }

    public function show(Request $request, string $queue): View
    {
        abort_unless(config()->has('admin.queues.'.$queue), 404);
        $who = in_array($request->query('who'), ['mine', 'unassigned'], true) ? $request->query('who') : null;

        return view('backend.corral.queue', [
            'key' => $queue,
            'queue' => config('admin.queues.'.$queue),
            'who' => $who,
            'items' => WorkItem::open()->where('queue', $queue)->with(['customer.plan', 'assignee'])
                ->when($who === 'mine', fn ($q) => $q->where('assigned_to', $request->user()->id))
                ->when($who === 'unassigned', fn ($q) => $q->whereNull('assigned_to'))->oldest()->paginate(10)->withQueryString(),
            // Staff who can open Corral, for "Assign to"
            'staff' => User::where('active', true)->orderBy('name')->get()->filter(fn ($u) => $u->hasPerm('corral'))->values(),
            'history' => WorkItem::whereNotNull('resolved_at')->where('queue', $queue)->with(['customer', 'resolver'])->latest('resolved_at')->paginate(25)->withQueryString(),
        ]);
    }

    public function resolve(Request $request, WorkItem $item): RedirectResponse
    {
        $item->update(['resolved_at' => now(), 'resolved_by' => $request->user()->id]);

        return back()->with('status', 'Marked as fixed');
    }
}
