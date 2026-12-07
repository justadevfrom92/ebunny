<?php

namespace App\Http\Controllers\Backend\Lando;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceWindow;
use App\Models\SiteNotice;
use App\Support\History;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Lando → Outage Banner: turn a notice on across the top of the website and My Account, and off again. */
class SiteNoticeController extends Controller
{
    public function index(): View
    {
        return view('backend.lando.notice', ['current' => SiteNotice::current(),
            'past' => SiteNotice::with(['creator', 'ender'])->latest('id')->paginate(10)->withQueryString()]);
    }

    /** Turn one on (it replaces any that's on). */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tone' => ['required', Rule::in(array_keys(SiteNotice::TONES))],
            'title' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:500'],
            'link_label' => ['nullable', 'string', 'max:60'],
            'link_url' => ['nullable', 'string', 'max:300', 'regex:#^(https?://|/)#'],
            'ends_at' => ['nullable', 'date', 'after:now'],
            'zips' => ['nullable', 'string', 'max:1000', 'regex:/^[\d\s,]*$/'],
        ], ['zips.regex' => 'ZIP codes only (5 digits, or the start of one like 770), separated by commas.', 'link_url.regex' => 'Use a full address (https://…) or a page on this site (/contact-us.html).']);
        SiteNotice::whereNull('ended_at')->update(['ended_at' => now(), 'ended_by' => $request->user()->id]);
        $n = SiteNotice::create($data + ['created_by' => $request->user()->id]);
        History::record(['model' => 'SiteNotice_model', 'group' => 'Admin Changes', 'record_id' => $n->id, 'action' => 'created', 'summary' => 'Website banner on: '.$n->title]);

        return redirect()->route('lando.notice')->with('status', 'The banner is on across the website and My Account.');
    }

    // ---------- Maintenance Mode ----------

    public function maintenance(): View
    {
        return view('backend.lando.maintenance', ['current' => MaintenanceWindow::current(),
            'past' => MaintenanceWindow::with(['creator', 'ender'])->latest('id')->paginate(10)->withQueryString()]);
    }

    /** On: My Account and sign-up show the maintenance page; the website shows a banner. */
    public function maintenanceOn(Request $request): RedirectResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:500'], 'ends_at' => ['nullable', 'date', 'after:now']]);
        MaintenanceWindow::whereNull('ended_at')->update(['ended_at' => now(), 'ended_by' => $request->user()->id]);
        $m = MaintenanceWindow::create($data + ['created_by' => $request->user()->id]);
        History::record(['model' => 'MaintenanceWindow_model', 'group' => 'Admin Changes', 'record_id' => $m->id, 'action' => 'created', 'summary' => 'Maintenance mode on: '.$m->message]);

        return redirect()->route('lando.maintenance')->with('status', 'Maintenance mode is on: My Account and sign-up are paused.');
    }

    public function maintenanceOff(Request $request, MaintenanceWindow $window): RedirectResponse
    {
        if (! $window->ended_at) {
            $window->update(['ended_at' => now(), 'ended_by' => $request->user()->id]);
            History::record(['model' => 'MaintenanceWindow_model', 'group' => 'Admin Changes', 'record_id' => $window->id, 'action' => 'updated', 'summary' => 'Maintenance mode off']);
        }

        return redirect()->route('lando.maintenance')->with('status', 'Maintenance mode is off: My Account and sign-up are back.');
    }

    public function end(Request $request, SiteNotice $notice): RedirectResponse
    {
        if (! $notice->ended_at) {
            $notice->update(['ended_at' => now(), 'ended_by' => $request->user()->id]);
            History::record(['model' => 'SiteNotice_model', 'group' => 'Admin Changes', 'record_id' => $notice->id, 'action' => 'updated', 'summary' => 'Website banner off: '.$notice->title]);
        }

        return redirect()->route('lando.notice')->with('status', 'The banner is off.');
    }
}
