<?php

namespace App\Http\Controllers\Backend\Sheriff;

use App\Http\Controllers\Controller;
use App\Models\AllowedIp;
use App\Models\ExportLog;
use App\Models\User;
use App\Support\History;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\IpUtils;

/** Sheriff → Allowed IPs: the office and VPN addresses staff can sign in from, and who may sign in from anywhere. */
class AllowedIpController extends Controller
{
    public function index(Request $request): View
    {
        $ranges = AllowedIp::pluck('range')->all();

        return view('backend.sheriff.allowed-ips', ['items' => AllowedIp::with('creator')->latest('id')->paginate(10),
            'myIp' => $request->ip(), 'myIpListed' => $ranges && IpUtils::checkIp((string) $request->ip(), $ranges),
            'anywhere' => User::where('ip_anywhere', true)->orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['range' => ['required', 'string', 'max:50', fn ($a, $v, $fail) => AllowedIp::valid($v) ? null : $fail('Enter an address like 203.0.113.10 or a range like 203.0.113.0/24.')],
            'label' => ['required', 'string', 'max:100']]);
        $data['range'] = trim($data['range']);
        // Turning the list on: it has to include the address you're on, or you'd be signed out right away
        if (! AllowedIp::active() && ! IpUtils::checkIp((string) $request->ip(), [$data['range']]) && ! $request->user()->ip_anywhere) {
            return back()->withInput()->withErrors(['range' => 'The first address has to include the one you\'re on now ('.$request->ip().'), or you\'d be locked out.']);
        }
        $ip = AllowedIp::create($data + ['created_by' => $request->user()->id]);
        History::record(['model' => 'AllowedIp_model', 'group' => 'Admin Changes', 'record_id' => $ip->id, 'action' => 'created', 'summary' => 'Allowed IP added: '.$ip->range.' ('.$ip->label.')']);

        return redirect()->route('sheriff.allowed-ips')->with('status', $ip->range.' added. Staff can sign in from the listed addresses only.');
    }

    public function destroy(Request $request, AllowedIp $allowedIp): RedirectResponse
    {
        $rest = AllowedIp::whereKeyNot($allowedIp->id)->pluck('range')->all();
        if ($rest && ! $request->user()->ip_anywhere && ! IpUtils::checkIp((string) $request->ip(), $rest)) {
            return back()->withErrors(['range' => 'Removing '.$allowedIp->range.' would lock you out: your address ('.$request->ip().') isn\'t in any other entry.']);
        }
        $allowedIp->delete();
        History::record(['model' => 'AllowedIp_model', 'group' => 'Admin Changes', 'record_id' => $allowedIp->id, 'action' => 'deleted', 'summary' => 'Allowed IP removed: '.$allowedIp->range]);

        return redirect()->route('sheriff.allowed-ips')->with('status', $rest ? $allowedIp->range.' removed.' : 'List empty: staff can sign in from anywhere again.');
    }

    /** Export Log: every file downloaded or exported from the admin; filter by person or file type. */
    public function exports(Request $request): View
    {
        $who = $request->integer('user') ?: null;
        $type = $request->query('type') ? (string) $request->query('type') : null;

        return view('backend.sheriff.export-log', ['who' => $who, 'type' => $type,
            'people' => User::whereIn('id', ExportLog::select('user_id'))->orderBy('name')->get(['id', 'name']),
            'types' => ExportLog::whereNotNull('type')->distinct()->orderBy('type')->pluck('type'),
            'items' => ExportLog::with(['user', 'impersonator'])->when($who, fn ($q) => $q->where('user_id', $who))->when($type, fn ($q) => $q->where('type', $type))
                ->latest('id')->paginate(10)->withQueryString()]);
    }

    /** Sheriff user page: may this person sign in from any IP address (travel, working from home)? */
    public function anywhere(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['ip_anywhere' => ['required', 'boolean'], 'ip_anywhere_reason' => ['nullable', 'required_if:ip_anywhere,1', 'string', 'max:200']],
            ['ip_anywhere_reason.required_if' => 'Say why (e.g. works from home).']);
        $user->forceFill(['ip_anywhere' => (bool) $data['ip_anywhere'], 'ip_anywhere_reason' => $data['ip_anywhere'] ? $data['ip_anywhere_reason'] : null])->save();
        History::record(['model' => 'AdminLogin_model', 'group' => 'Logins', 'record_id' => $user->id, 'action' => 'updated', 'summary' => ($user->ip_anywhere ? 'May sign in from any IP address: '.$user->ip_anywhere_reason : 'Back to allowed IP addresses only').' (by '.$request->user()->name.')']);

        return back()->with('status', $user->name.($user->ip_anywhere ? ' can sign in from any IP address.' : ' can sign in from the allowed IP addresses only.'));
    }
}
