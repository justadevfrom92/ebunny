<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\OrderRejection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Corral → Rejected Orders: switches and move-ins the utility turned down, why, how to fix it, and whether it was fixed. */
class RejectionController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(array_keys(OrderRejection::STATUSES))]])['status'] ?? 'open';
        $counts = OrderRejection::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $reasons = OrderRejection::where('created_at', '>=', now()->subDays(90))->selectRaw('reason, count(*) n')->groupBy('reason')->orderByDesc('n')->pluck('n', 'reason');

        return view('backend.corral.rejections', ['rows' => OrderRejection::with(['customer', 'user', 'resolver'])->where('status', $status)->oldest()->paginate(10)->withQueryString(),
            'status' => $status, 'counts' => $counts, 'reasons' => $reasons]);
    }

    /** Record why the utility rejected the order (from the account page) */
    public function store(Request $request, Customer $customer): RedirectResponse
    {
        $d = $request->validate(['reason' => ['required', Rule::in(array_keys(config('corral.rejections')))], 'note' => ['nullable', 'string', 'max:500']]);
        $r = $customer->rejections()->create($d + ['user_id' => $request->user()->id]);
        $customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Enrollment', 'action' => 'Order Rejected', 'priority' => 'High',
            'body' => 'Utility rejected the order: '.$r->reason.'.'.($r->note ? ' '.$r->note : '').' Fix: '.$r->fix()]);

        return back()->with('status', 'Rejection #'.$r->id.' saved. How to fix it: '.$r->fix());
    }

    public function resolve(Request $request, OrderRejection $rejection): RedirectResponse
    {
        abort_unless($rejection->status === 'open', 422, 'This one is already done.');
        $d = $request->validate(['do' => ['required', Rule::in(['resent', 'cancelled'])], 'note' => ['nullable', 'string', 'max:500']]);
        $rejection->update(['status' => $d['do'], 'resolved_by' => $request->user()->id, 'resolved_at' => now(), 'note' => trim(($rejection->note ? $rejection->note.' · ' : '').($d['note'] ?? '')) ?: null]);
        $rejection->customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Enrollment',
            'action' => $d['do'] === 'resent' ? 'Order Resent' : 'Order Cancelled', 'priority' => 'Normal',
            'body' => 'Rejected order ('.$rejection->reason.') '.($d['do'] === 'resent' ? 'fixed and sent again.' : 'cancelled.').($d['note'] ?? '' ? ' '.$d['note'] : '')]);

        return back()->with('status', 'Rejection #'.$rejection->id.' marked '.strtolower(OrderRejection::STATUSES[$d['do']][0]).'.');
    }
}
