<?php

namespace App\Support;

use App\Models\Page;
use Illuminate\Support\Collection;

/** Customer help articles: the website pages under config corral.article_rating_prefixes (e.g. get-to-learnin/) */
class HelpArticles
{
    public const STOP = ['the', 'and', 'for', 'you', 'your', 'our', 'with', 'this', 'that', 'have', 'has', 'was', 'are', 'can', 'not', 'but', 'what', 'how', 'why', 'when', 'from', 'about', 'will', 'just', 'please', 'thanks', 'thank', 'hello', 'need', 'help', 'question', 'account', 'there', 'they', 'them', 'were', 'been', 'would', 'could', 'should', 'want', 'like', 'know', 'does', 'did', 'get', 'got', 'its', 'any', 'all', 'one', 'out', 'who', 'yes', 'hi', 'can\'t', 'don\'t', 'into', 'more', 'some', 'than', 'then', 'also', 'still', 'only', 'very', 'much', 'here', 'their', 'which', 'where', 'other', 'after', 'before'];

    public static function query()
    {
        return Page::where('status', 'Published')->where(fn ($w) => collect(config('corral.article_rating_prefixes'))->each(fn ($p) => $w->orWhere('path', 'like', $p.'%')));
    }

    public static function words(string $text): Collection
    {
        return collect(preg_split('/[^\p{L}\p{N}\']+/u', mb_strtolower($text)))->map(fn ($w) => trim($w, "'"))
            ->filter(fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, self::STOP, true) && ! ctype_digit($w))->values();
    }

    /** Published articles scored against $text, best first: [page, score] */
    public static function match(string $text, ?Collection $pages = null): Collection
    {
        $words = self::words($text)->unique()->take(40);
        if ($words->isEmpty()) {
            return collect();
        }
        $pages ??= self::query()->get(['id', 'path', 'title', 'meta_description']);

        return $pages->map(function ($p) use ($words) {
            $title = mb_strtolower($p->title);
            $meta = mb_strtolower((string) $p->meta_description);
            $score = $words->sum(fn ($w) => (str_contains($title, $w) ? 2 : 0) + (str_contains($meta, $w) ? 1 : 0)
                + (mb_strlen($w) >= 5 && str_contains($title, mb_substr($w, 0, 5)) ? 1 : 0));

            return ['page' => $p, 'score' => $score];
        })->filter(fn ($r) => $r['score'] > 0)->sortByDesc('score')->values();
    }

    /** Articles nobody has reviewed (or edited) in config cms.help_articles.review_months */
    public static function stale(): Collection
    {
        $cut = now()->subMonths((int) config('cms.help_articles.review_months', 6));

        return self::query()->where(fn ($q) => $q->where(fn ($r) => $r->whereNull('reviewed_at')->where('updated_at', '<', $cut))->orWhere('reviewed_at', '<', $cut))
            ->orderByRaw('coalesce(reviewed_at, updated_at)')->get();
    }
}
