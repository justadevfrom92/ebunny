<?php

namespace App\Http\Controllers\Backend\Lando;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Frontend\ArticleRatingController;
use App\Models\MaintenanceWindow;
use App\Models\Page;
use App\Models\SiteNotice;
use App\Support\History;
use App\Support\OutageTexts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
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

    /** Lando → Outage History: past outage banners with when they started and ended, by ZIP */
    public function history(Request $request): View
    {
        $f = $request->validate(['zip' => ['nullable', 'digits_between:3,5'], 'days' => ['nullable', Rule::in([90, 365, 730])]]);
        $days = (int) ($f['days'] ?? 365);
        $all = SiteNotice::with(['creator', 'ender'])->where('tone', 'outage')->where('created_at', '>=', now()->subDays($days))->latest('id')->get()
            ->when($f['zip'] ?? null, fn ($c, $z) => $c->filter(fn ($n) => ! $n->zipList() || collect($n->zipList())->contains(fn ($p) => str_starts_with($z, $p) || str_starts_with($p, $z))))->values();
        $ended = $all->filter(fn ($n) => $n->endedAt());
        $minutes = $ended->map(fn ($n) => $n->created_at->diffInMinutes($n->endedAt()));
        $page = max(1, (int) $request->query('page', 1));

        return view('backend.lando.outage-history', ['f' => $f, 'days' => $days,
            'outages' => new LengthAwarePaginator($all->forPage($page, 10)->values(), $all->count(), 10, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'stats' => ['count' => $all->count(), 'avg' => $minutes->count() ? (int) round($minutes->avg()) : null, 'longest' => $minutes->max()]]);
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
        $texting = $data['tone'] === 'outage' && $request->boolean('text_customers');
        $n = SiteNotice::create($data + ['created_by' => $request->user()->id, 'text_customers' => $texting]);
        History::record(['model' => 'SiteNotice_model', 'group' => 'Admin Changes', 'record_id' => $n->id, 'action' => 'created', 'summary' => 'Website banner on: '.$n->title]);
        $sent = $texting ? OutageTexts::send($n) : null;

        return redirect()->route('lando.notice')->with('status', 'The banner is on across the website and My Account.'.($texting ? ' Outage text sent to '.number_format($sent).' '.str('customer')->plural($sent).' in the affected ZIPs.' : ''));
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
        $cleared = null;
        if (! $notice->ended_at) {
            $notice->update(['ended_at' => now(), 'ended_by' => $request->user()->id]);
            History::record(['model' => 'SiteNotice_model', 'group' => 'Admin Changes', 'record_id' => $notice->id, 'action' => 'updated', 'summary' => 'Website banner off: '.$notice->title]);
            // The all-clear text to the customers who got the outage text (unless it's not over, e.g. it's being replaced)
            if ($notice->text_customers && $request->boolean('all_clear', true)) {
                $cleared = OutageTexts::allClear($notice);
            }
        }

        return redirect()->route('lando.notice')->with('status', 'The banner is off.'.($cleared !== null ? ' All-clear text sent to '.number_format($cleared).' '.str('customer')->plural($cleared).'.' : ''));
    }

    /** Article Ratings: each help article's "Was this helpful?" votes, least helpful first, and what people said was missing */
    public function ratings(Request $request): View
    {
        $pages = Page::get()->filter(fn ($p) => ArticleRatingController::rates($p))->keyBy('id');
        $votes = DB::table('page_ratings')->whereIn('page_id', $pages->keys())->selectRaw('page_id, sum(helpful) yes, count(*) n')->groupBy('page_id')->get()->keyBy('page_id');
        $rows = $pages->map(fn ($p) => ['page' => $p, 'yes' => (int) ($votes[$p->id]->yes ?? 0), 'n' => (int) ($votes[$p->id]->n ?? 0)])
            ->map(fn ($r) => $r + ['pct' => $r['n'] ? (int) round($r['yes'] / $r['n'] * 100) : null])
            ->sortBy(fn ($r) => [$r['pct'] === null ? 1 : 0, $r['pct'] ?? 0, -$r['n']])->values();

        return view('backend.lando.ratings', ['rows' => $rows, 'comments' => DB::table('page_ratings')->join('pages', 'pages.id', '=', 'page_ratings.page_id')
            ->where('helpful', false)->whereNotNull('comment')->orderByDesc('page_ratings.created_at')->select('page_ratings.*', 'pages.title')->paginate(10)]);
    }
}
