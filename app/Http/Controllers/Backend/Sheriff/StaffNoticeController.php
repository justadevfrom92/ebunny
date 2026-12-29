<?php

namespace App\Http\Controllers\Backend\Sheriff;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\OnCallShift;
use App\Models\PolicyRead;
use App\Models\PolicyUpdate;
use App\Models\Role;
use App\Support\OnCall;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Sheriff → On-Call (who gets system alerts after hours) and Policy Updates (staff confirm they've read them) */
class StaffNoticeController extends Controller
{
    public function onCall(): View
    {
        return view('backend.sheriff.on-call', ['shifts' => OnCallShift::with(['user', 'creator'])->whereDate('ends_on', '>=', today()->subDays(30))->orderBy('starts_on')->paginate(10),
            'now' => OnCall::current(), 'afterHours' => OnCall::afterHours(), 'staff' => AdminNotification::appUsers('sheriff')->sortBy('name')]);
    }

    public function storeShift(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('configure'), 403);
        $d = $request->validate(['user_id' => ['required', Rule::in(AdminNotification::appUsers('sheriff')->pluck('id')->all())], 'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'], 'note' => ['nullable', 'string', 'max:200']], ['user_id.in' => 'Pick someone who can open Sheriff.']);
        $s = OnCallShift::create($d + ['created_by' => $request->user()->id]);

        return back()->with('status', 'On-call #'.$s->id.' saved: '.$s->user->name.', '.$s->starts_on->format('n/j').'–'.$s->ends_on->format('n/j/Y').'.');
    }

    public function destroyShift(Request $request, OnCallShift $shift): RedirectResponse
    {
        abort_unless($request->user()->can('configure'), 403);
        $shift->delete();

        return back()->with('status', 'On-call #'.$shift->id.' removed.');
    }

    public function policies(): View
    {
        return view('backend.sheriff.policies', ['rows' => PolicyUpdate::withCount('reads')->with('creator')->latest()->paginate(10), 'roles' => Role::orderBy('name')->pluck('name', 'id')]);
    }

    public function policy(PolicyUpdate $policy): View
    {
        $reads = $policy->reads()->with('user')->get()->keyBy('user_id');

        return view('backend.sheriff.policy', ['p' => $policy, 'audience' => $policy->audience(), 'reads' => $reads, 'roles' => Role::orderBy('name')->pluck('name', 'id')]);
    }

    public function storePolicy(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('configure'), 403);
        $d = $request->validate(['title' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:10000'], 'roles' => ['nullable', 'array'], 'roles.*' => ['integer', 'exists:roles,id']]);
        $p = PolicyUpdate::create(['title' => $d['title'], 'body' => $d['body'], 'roles' => array_values(array_map('intval', $d['roles'] ?? [])) ?: null, 'created_by' => $request->user()->id]);
        AdminNotification::notify($p->audience(), 'policy', 'New policy update: '.$p->title, 'Read it and confirm.', route('admin.policies.show', $p));

        return redirect()->route('sheriff.policies.show', $p)->with('status', 'Policy update #'.$p->id.' posted to '.$p->audience()->count().' staff.');
    }

    // ---------- For every staff member (outside any one app) ----------

    public function read(Request $request, PolicyUpdate $policy): View
    {
        abort_unless(PolicyUpdate::for($request->user())->whereKey($policy->id)->exists() || $request->user()->can('configure'), 404);

        return view('backend.policy-read', ['p' => $policy, 'read' => PolicyRead::where('policy_update_id', $policy->id)->where('user_id', $request->user()->id)->first()]);
    }

    public function confirm(Request $request, PolicyUpdate $policy): RedirectResponse
    {
        abort_unless(PolicyUpdate::for($request->user())->whereKey($policy->id)->exists(), 404);
        PolicyRead::firstOrCreate(['policy_update_id' => $policy->id, 'user_id' => $request->user()->id], ['read_at' => now()]);

        return redirect()->route('admin.launcher')->with('status', 'Thanks — marked as read.');
    }
}
