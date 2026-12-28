<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\ReportRun;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Corral → Export Approvals (Leads): exports over config admin.export_approval.rows rows wait here before they can be downloaded. */
class ExportApprovalController extends Controller
{
    public const SHOW = ['waiting' => 'Waiting', 'approved' => 'Approved', 'denied' => 'Denied'];

    public function index(Request $request): View
    {
        abort_unless($request->user()->isLead() || $request->user()->can('configure'), 403);
        $show = $request->validate(['show' => ['nullable', Rule::in(array_keys(self::SHOW))]])['show'] ?? 'waiting';
        $counts = ReportRun::whereNotNull('approval')->selectRaw('approval, count(*) n')->groupBy('approval')->pluck('n', 'approval');

        return view('backend.corral.export-approvals', ['rows' => ReportRun::with(['user', 'approver'])->where('approval', $show)->latest('id')->paginate(10)->withQueryString(),
            'show' => $show, 'counts' => $counts]);
    }

    public function decide(Request $request, ReportRun $run): RedirectResponse
    {
        abort_unless($request->user()->isLead() || $request->user()->can('configure'), 403);
        abort_unless($run->approval === 'waiting', 422, 'This export was already decided.');
        abort_if($run->user_id === $request->user()->id, 403, 'Someone else approves your own exports.');
        $d = $request->validate(['do' => ['required', Rule::in(['approved', 'denied'])], 'note' => ['nullable', 'string', 'max:300', 'required_if:do,denied']],
            ['note.required_if' => 'Say why it was denied.']);
        $run->forceFill(['approval' => $d['do'], 'approved_by' => $request->user()->id, 'approved_at' => now(), 'approval_note' => $d['note'] ?? null])->save();
        if ($run->user) {
            AdminNotification::notify($run->user, 'export_approval', 'Export '.($d['do'] === 'approved' ? 'approved' : 'denied').': '.$run->label(),
                $request->user()->name.($d['note'] ?? '' ? ': '.$d['note'] : ''), route('admin.files.show', $run));
        }

        return back()->with('status', 'Export #'.$run->id.' '.$d['do'].'.');
    }
}
