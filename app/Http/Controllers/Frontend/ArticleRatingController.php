<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** "Was this helpful?" on help articles (pages under config site_ratings.prefixes). One vote per visitor per article; voting again changes it. */
class ArticleRatingController extends Controller
{
    public static function rates(Page $page): bool
    {
        return $page->status === 'Published' && collect(config('corral.article_rating_prefixes'))->contains(fn ($p) => str_starts_with(ltrim((string) $page->path, '/'), $p));
    }

    public function store(Request $request, Page $page): RedirectResponse
    {
        abort_unless(self::rates($page), 404);
        $data = $request->validate(['helpful' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:300']]);
        $visitor = hash('sha256', $request->ip().'|'.$request->userAgent().'|'.config('app.key'));
        DB::table('page_ratings')->updateOrInsert(['page_id' => $page->id, 'visitor' => $visitor],
            ['helpful' => (bool) $data['helpful'], 'comment' => $data['helpful'] ? null : ($data['comment'] ?? null), 'created_at' => now()]);

        return redirect(url($page->path).'#rate')->with('rated', $data['helpful'] ? 'yes' : 'no');
    }
}
