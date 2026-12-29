<?php

namespace App\Http\Controllers\Backend\Ranger;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\TicketTagRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Ranger → Auto Tags: keywords that tag tickets as customer messages come in */
class AutoTagController extends Controller
{
    public function index(): View
    {
        $rules = TicketTagRule::with('creator')->orderBy('tag')->orderBy('keyword')->paginate(10);
        $counts = collect(SupportTicket::whereNotNull('tags')->where('created_at', '>=', now()->subDays(30))->pluck('tags'))->flatten()->countBy();

        return view('backend.ranger.auto-tags', ['rules' => $rules, 'counts' => $counts]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $this->valid($request);
        $r = TicketTagRule::create($d + ['active' => true, 'created_by' => $request->user()->id]);

        return back()->with('status', 'Auto tag #'.$r->id.' saved: "'.$r->keyword.'" → '.$r->tag.'.');
    }

    public function update(Request $request, TicketTagRule $rule): RedirectResponse
    {
        $rule->update($this->valid($request) + ['active' => $request->boolean('active')]);

        return back()->with('status', 'Auto tag #'.$rule->id.' saved.');
    }

    public function destroy(TicketTagRule $rule): RedirectResponse
    {
        $rule->delete();

        return back()->with('status', 'Auto tag #'.$rule->id.' removed.');
    }

    private function valid(Request $request): array
    {
        $d = $request->validate(['keyword' => ['required', 'string', 'min:3', 'max:80'], 'tag' => ['required', 'string', 'max:40', 'regex:/^[\pL\pN][\pL\pN \-]*$/u']],
            ['tag.regex' => 'Use letters, numbers, spaces and dashes for the tag.']);

        return ['keyword' => trim($d['keyword']), 'tag' => trim($d['tag'])];
    }
}
