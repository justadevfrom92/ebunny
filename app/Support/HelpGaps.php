<?php

namespace App\Support;

use App\Models\HelpGapItem;
use App\Models\HelpGapRun;
use App\Models\Phonecall;
use App\Models\SupportTicket;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Monthly help article gaps report (runs on the 1st for last month; Lando → Help Articles):
 * what customers asked about in tickets and calls, grouped into issues, each checked against the published
 * help articles. Issues with no good article land in the help article section as "Needs an article",
 * where Marketing can start a draft article from them (with the customers' own questions as a starting point).
 */
class HelpGaps
{
    public static function run(?Carbon $month = null): HelpGapRun
    {
        $month = ($month ?? now()->subMonthNoOverflow())->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $min = (int) config('cms.help_articles.gap_min_tickets', 2);

        // Tickets: subject + the customer's first message
        $tickets = SupportTicket::with(['messages' => fn ($q) => $q->where('author', 'customer')->orderBy('created_at')])->whereBetween('created_at', [$month, $end])->get()
            ->map(fn ($t) => ['subject' => $t->subject, 'text' => $t->subject.' '.Str::limit((string) $t->messages->first()?->body, 600, '')]);
        $words = $tickets->map(fn ($t) => HelpArticles::words($t['text'])->unique()->values());
        $df = $words->flatten()->countBy()->filter(fn ($n) => $n >= $min)->sortDesc()->take(15);

        // Each ticket counts once, under its most common word
        $groups = [];
        foreach ($tickets as $i => $t) {
            $best = $df->keys()->first(fn ($w) => $words[$i]->contains($w));
            if ($best) {
                $groups[$best][] = $t['subject'];
            }
        }
        $issues = collect($groups)->map(fn ($subjects, $word) => ['issue' => self::label($word, $subjects), 'word' => $word, 'tickets' => count($subjects), 'calls' => 0,
            'examples' => collect($subjects)->unique()->take(4)->values()->all()]);

        // Calls: the call reason staff picked; joins a ticket issue that shares its word
        $calls = Phonecall::whereBetween('started_at', [$month, $end])->whereNotNull('user_id')->whereNotIn('disposition', ['', MissedCalls::DISPOSITION])
            ->selectRaw('disposition, count(*) n')->groupBy('disposition')->pluck('n', 'disposition');
        foreach ($calls as $reason => $n) {
            $hit = $issues->keys()->first(fn ($w) => HelpArticles::words($reason)->contains($w));
            if ($hit !== null) {
                $issues[$hit] = array_merge($issues[$hit], ['calls' => $issues[$hit]['calls'] + $n]);
            } else {
                $issues['call:'.$reason] = ['issue' => $reason, 'word' => $reason, 'tickets' => 0, 'calls' => $n, 'examples' => ['Phone calls logged as "'.$reason.'"']];
            }
        }

        $pages = HelpArticles::query()->get(['id', 'path', 'title', 'meta_description']);
        $dismissed = HelpGapItem::where('status', 'dismissed')->pluck('issue')->map(fn ($i) => mb_strtolower($i))->all();

        return DB::transaction(function () use ($month, $tickets, $calls, $issues, $pages, $dismissed) {
            $old = HelpGapRun::whereDate('month', $month->toDateString())->first();
            if ($old) {
                HelpGapItem::where('help_gap_run_id', $old->id)->delete();
                $old->delete();
            }
            $run = HelpGapRun::create(['month' => $month->toDateString(), 'tickets' => $tickets->count(), 'calls' => (int) $calls->sum(), 'ran_at' => now()]);
            foreach ($issues->sortByDesc(fn ($i) => $i['tickets'] * 3 + $i['calls'])->take(25) as $i) {
                $best = HelpArticles::match($i['issue'].' '.implode(' ', $i['examples']), $pages)->first();
                $covered = $best && $best['score'] >= (int) config('cms.help_articles.gap_score', 3);
                $run->items()->create(['issue' => mb_substr($i['issue'], 0, 120), 'tickets' => $i['tickets'], 'calls' => $i['calls'], 'examples' => $i['examples'],
                    'closest_page_id' => $best['page']->id ?? null,
                    'status' => in_array(mb_strtolower($i['issue']), $dismissed, true) ? 'dismissed' : ($covered ? 'covered' : 'open')]);
            }

            return $run;
        });
    }

    /** The question customers asked most in this group, in their words (the most common subject) */
    private static function label(string $word, array $subjects): string
    {
        $top = collect($subjects)->map(fn ($s) => trim(preg_replace('/\s+/', ' ', $s)))->filter()
            ->groupBy(fn ($s) => mb_strtolower(rtrim($s, '?.! ')))->sortByDesc(fn ($g) => $g->count())->first();

        return $top ? Str::limit(rtrim($top->first(), '.! '), 110, '…') : Str::title($word);
    }
}
