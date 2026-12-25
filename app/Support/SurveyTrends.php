<?php

namespace App\Support;

use App\Models\Survey;
use App\Models\SurveyQuestion;
use App\Models\SurveyResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Survey trends: month by month for the last 12 months, the number of responses, NPS (the first 0–10 question)
 * and the average score of every 0–10 and scale question; and which scores moved most, comparing the last
 * 3 months with the 3 before.
 */
class SurveyTrends
{
    /** Questions that have a score: 0–10 ratings and ordered scales */
    public static function scored(Survey $survey): Collection
    {
        return $survey->questions->whereIn('type', ['rating', 'scale'])->values();
    }

    /** One answer's score: 0–10 as given, a scale as 1..n */
    public static function score(SurveyQuestion $q, $answer): ?float
    {
        if ($answer === null || $answer === '') {
            return null;
        }
        if ($q->type === 'rating') {
            return is_numeric($answer) ? (float) $answer : null;
        }
        $i = array_search($answer, $q->choices(), true);

        return $i === false ? null : (float) $i + 1;
    }

    /** @return Collection<string, array{month: Carbon, n: int, nps: ?int, avg: array<int, ?float>}> */
    public static function monthly(Survey $survey, int $months = 12): Collection
    {
        $from = now()->startOfMonth()->subMonths($months - 1);
        $responses = SurveyResponse::where('survey_id', $survey->id)->where('created_at', '>=', $from)->get()->groupBy(fn ($r) => $r->created_at->format('Y-m'));
        $scored = self::scored($survey);
        $rating = $survey->questions->firstWhere('type', 'rating');

        return collect(range(0, $months - 1))->map(fn ($i) => $from->copy()->addMonths($i))->mapWithKeys(function ($m) use ($responses, $scored, $rating) {
            $rs = $responses->get($m->format('Y-m'), collect());

            return [$m->format('Y-m') => [
                'month' => $m, 'n' => $rs->count(),
                'nps' => $rating ? SurveyStats::nps($rs->map(fn ($r) => $r->answer($rating))->filter(fn ($a) => is_numeric($a))->map(fn ($a) => (int) $a)->values()) : null,
                'avg' => $scored->mapWithKeys(function ($q) use ($rs) {
                    $s = $rs->map(fn ($r) => self::score($q, $r->answer($q)))->filter(fn ($v) => $v !== null);

                    return [$q->id => $s->count() ? round($s->avg(), 2) : null];
                })->all(),
            ]];
        });
    }

    /**
     * Each scored question, the last 3 months against the 3 before: [q, now, before, change, of], biggest change first.
     * Only questions answered in both stretches.
     */
    public static function movers(Survey $survey): Collection
    {
        $now = now()->startOfMonth()->subMonths(2);
        $before = $now->copy()->subMonths(3);
        $all = SurveyResponse::where('survey_id', $survey->id)->where('created_at', '>=', $before)->get();
        [$recent, $earlier] = $all->partition(fn ($r) => $r->created_at->gte($now));

        return self::scored($survey)->map(function ($q) use ($recent, $earlier) {
            $avg = fn ($rs) => ($s = $rs->map(fn ($r) => self::score($q, $r->answer($q)))->filter(fn ($v) => $v !== null))->count() ? round($s->avg(), 2) : null;
            [$a, $b] = [$avg($recent), $avg($earlier)];

            return $a === null || $b === null ? null : ['q' => $q, 'now' => $a, 'before' => $b, 'change' => round($a - $b, 2), 'of' => $q->type === 'rating' ? 10 : count($q->choices())];
        })->filter()->sortByDesc(fn ($m) => abs($m['change']) / $m['of'])->values();
    }
}
