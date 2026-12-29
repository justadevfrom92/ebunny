<?php

namespace App\Http\Controllers\Backend\Lando;

use App\Http\Controllers\Controller;
use App\Models\ContentBlock;
use App\Models\HelpGapItem;
use App\Models\HelpGapRun;
use App\Models\Page;
use App\Support\Export;
use App\Support\HelpArticles;
use App\Support\HelpGaps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Lando → Help Articles: the monthly gaps report (what customers asked about that no article answers),
 * starting a draft article from an issue, and articles due for a review.
 */
class HelpArticleController extends Controller
{
    public function index(Request $request): View
    {
        $runs = HelpGapRun::orderByDesc('month')->get();
        $run = $request->filled('run') ? $runs->firstWhere('id', (int) $request->query('run')) : $runs->first();
        $show = $request->validate(['show' => ['nullable', Rule::in(array_keys(HelpGapItem::STATUSES))]])['show'] ?? 'open';
        $items = $run ? $run->items()->with(['closest', 'page', 'handler'])->get() : collect();

        return view('backend.lando.help-articles', ['runs' => $runs, 'run' => $run, 'show' => $show, 'counts' => $items->countBy('status'),
            'items' => $items->where('status', $show)->values(), 'stale' => HelpArticles::stale(), 'articles' => HelpArticles::query()->count()]);
    }

    public function run(): RedirectResponse
    {
        $r = HelpGaps::run();

        return redirect()->route('lando.help-articles', ['run' => $r->id])->with('status', 'Gaps report for '.$r->month->format('F Y').': '.$r->items()->where('status', 'open')->count().' issues need an article.');
    }

    public function download(HelpGapRun $run)
    {
        $rows = $run->items()->with('closest')->get()->map(fn ($i) => [$i->id, $i->issue, $i->tickets, $i->calls, HelpGapItem::STATUSES[$i->status] ?? $i->status,
            $i->closest?->title ?? '', implode(' | ', $i->examples ?? [])]);
        $csv = Export::build('csv', ['Issue #', 'Issue', 'Tickets', 'Calls', 'Status', 'Closest Article', 'What Customers Asked'], $rows, 'Help Article Gaps');

        return response($csv, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="help-article-gaps-'.$run->month->format('Y-m').'.csv"']);
    }

    /** Start a draft article from an issue: a Draft page under get-to-learnin/ with the customers' questions to build from */
    public function draft(Request $request, HelpGapItem $item): RedirectResponse
    {
        abort_unless(in_array($item->status, ['open', 'covered'], true), 422, 'A draft was already started or the issue was dismissed.');
        $prefix = rtrim((string) (config('corral.article_rating_prefixes')[0] ?? 'get-to-learnin/'), '/');
        $hub = Page::where('path', $prefix)->first();
        $slug = Str::slug(Str::limit($item->issue, 60, ''));
        $path = $prefix.'/'.$slug;
        for ($n = 2; Page::where('path', $path)->exists(); $n++) {
            $path = $prefix.'/'.$slug.'-'.$n;
        }
        $html = '<h2>'.e(rtrim($item->issue, '?')).'</h2>'."\n".'<p>Write the answer here.</p>'."\n".'<!-- What customers asked: '.e(implode(' | ', $item->examples ?? [])).' -->';
        $block = ContentBlock::create(['name' => 'Help: '.Str::limit($item->issue, 80, ''), 'html' => $html, 'site_id' => $hub?->site_id, 'updated_by' => $request->user()->id]);
        $page = Page::create(['path' => $path, 'title' => Str::limit(rtrim($item->issue, '?'), 150, ''), 'status' => 'Draft', 'site_id' => $hub?->site_id ?? 1,
            'template_id' => $hub?->template_id, 'content_primary_id' => $block->id, 'meta_description' => Str::limit(implode(' ', $item->examples ?? []), 280, '')]);
        $item->update(['status' => 'drafted', 'page_id' => $page->id, 'handled_by' => $request->user()->id]);

        return redirect()->route('lando.pages.edit', $page)->with('status', 'Draft article started from the gaps report. Write the answer in its content block, then publish.');
    }

    public function dismiss(Request $request, HelpGapItem $item): RedirectResponse
    {
        $item->update(['status' => 'dismissed', 'handled_by' => $request->user()->id]);

        return back()->with('status', 'Issue #'.$item->id.' dismissed (it stays dismissed in later months).');
    }

    public function reviewed(Request $request, Page $page): RedirectResponse
    {
        abort_unless(HelpArticles::query()->whereKey($page->id)->exists(), 404);
        $page->forceFill(['reviewed_at' => now(), 'reviewed_by' => $request->user()->id])->saveQuietly();

        return back()->with('status', '"'.$page->title.'" marked as reviewed.');
    }
}
