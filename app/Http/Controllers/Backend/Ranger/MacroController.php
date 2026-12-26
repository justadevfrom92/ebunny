<?php

namespace App\Http\Controllers\Backend\Ranger;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\TicketMacro;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Ranger → Macros: saved ticket replies. Picking one on a ticket fills the message, "Then set the ticket to" and the topic. */
class MacroController extends Controller
{
    public function index(Request $request): View
    {
        $me = $request->user();
        $macros = TicketMacro::with('user')->for($me)->orderByDesc('uses')->orderBy('name')->paginate(10)->withQueryString();
        $edit = $request->filled('edit') ? TicketMacro::for($me)->find($request->integer('edit')) : null;

        return view('backend.ranger.macros', ['macros' => $macros, 'edit' => $edit && $this->canEdit($request, $edit) ? $edit : null]);
    }

    public function store(Request $request, ?TicketMacro $macro = null): RedirectResponse
    {
        if ($macro?->exists) {
            abort_unless($this->canEdit($request, $macro), 403);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:5000'],
            'body_es' => ['nullable', 'string', 'max:5000'],
            'status' => ['nullable', Rule::in(['waiting', 'solved'])],
            'topic' => ['nullable', Rule::in(array_keys(SupportTicket::TOPICS))],
            'shared' => ['nullable', 'boolean'],
        ]);
        $data['shared'] = $request->boolean('shared') && $request->user()->isLead();
        $macro?->exists ? $macro->update($data) : $macro = TicketMacro::create($data + ['user_id' => $request->user()->id]);

        return redirect()->route('ranger.macros')->with('status', 'Macro “'.$macro->name.'” saved.');
    }

    public function destroy(Request $request, TicketMacro $macro): RedirectResponse
    {
        abort_unless($this->canEdit($request, $macro), 403);
        $macro->delete();

        return redirect()->route('ranger.macros')->with('status', 'Macro removed.');
    }

    /** Your own macros; shared ones are edited by Leads */
    private function canEdit(Request $request, TicketMacro $m): bool
    {
        return $m->user_id === $request->user()->id || ($m->shared && $request->user()->isLead());
    }
}
