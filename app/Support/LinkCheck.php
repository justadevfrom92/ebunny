<?php

namespace App\Support;

use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Website broken link check (Lando → Website Checks; weekly, and on demand). Every link on every published page:
 * links to our own pages must open; links to other sites are asked for a response (config cms.link_check.external).
 * Each run replaces the last one's results.
 */
class LinkCheck
{
    public static function run(): array
    {
        $found = [];   // url => [page paths]
        foreach (Page::with(['components.block', 'site'])->where('status', 'Published')->whereNull('redirect')->get() as $page) {
            foreach (self::links($page) as $url) {
                $found[$url][] = '/'.ltrim($page->path, '/');
            }
        }
        $checked = [];
        foreach ($found as $url => $pages) {
            [$status, $error] = self::status($url);
            foreach (array_unique($pages) as $on) {
                $checked[] = ['url' => mb_substr($url, 0, 500), 'found_on' => mb_substr($on, 0, 300), 'status' => $status, 'error' => $error ? mb_substr($error, 0, 200) : null, 'checked_at' => now()];
            }
        }
        DB::transaction(function () use ($checked) {
            DB::table('link_checks')->delete();
            foreach (array_chunk($checked, 200) as $chunk) {
                DB::table('link_checks')->insert($chunk);
            }
        });

        return ['links' => count($found), 'broken' => collect($checked)->filter(fn ($r) => self::broken($r['status'], $r['error']))->pluck('url')->unique()->count()];
    }

    public static function broken(?int $status, ?string $error): bool
    {
        return $error !== null || $status === null || $status >= 400;
    }

    /** Every href on a page: its content areas, components, head content, or its built-in HTML file */
    public static function links(Page $page): array
    {
        $html = '';
        if ($page->file && is_file(public_path('frontend/'.$page->file))) {
            $html = (string) file_get_contents(public_path('frontend/'.$page->file));
        } else {
            $src = $page->contentSource();
            foreach (['primary', 'secondary', 'parent', 'auxiliary'] as $area) {
                $html .= SiteContent::expand($src->areaBlock($area)?->html, $page->site);
            }
            foreach ($page->components as $c) {
                $html .= SiteContent::expand($c->block?->html, $page->site);
            }
            $html .= (string) $page->head_content;
        }
        preg_match_all('/<a\b[^>]*\bhref\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $html, $m);

        return collect($m[2])->zip($m[3])->map(fn ($p) => trim(html_entity_decode($p[0] !== '' ? $p[0] : (string) $p[1])))
            ->filter(fn ($u) => $u !== '' && ! preg_match('/^(#|mailto:|tel:|sms:|javascript:|\{\{|\[\[)/i', $u))
            ->map(fn ($u) => preg_replace('/#.*$/', '', $u))->filter()->unique()->values()->all();
    }

    /** [status, error] for one link */
    public static function status(string $url): array
    {
        $own = rtrim((string) config('app.url'), '/');
        if (str_starts_with($url, $own)) {
            $url = substr($url, strlen($own)) ?: '/';
        }
        if (! preg_match('#^https?://#i', $url)) {
            return self::internal('/'.ltrim(parse_url($url, PHP_URL_PATH) ?? '', '/'));
        }
        if (! config('cms.link_check.external', true)) {
            return [200, null];
        }
        try {
            $res = Http::timeout(8)->withHeaders(['User-Agent' => 'LinkCheck'])->head($url);
            if (in_array($res->status(), [403, 405], true)) {
                $res = Http::timeout(8)->withHeaders(['User-Agent' => 'LinkCheck'])->get($url);
            }

            return [$res->status(), null];
        } catch (Throwable $e) {
            return [null, 'No answer: '.class_basename($e)];
        }
    }

    private static function internal(string $path): array
    {
        if (is_file(public_path(ltrim($path, '/'))) || is_file(public_path('frontend/'.ltrim($path, '/')))) {
            return [200, null];
        }
        try {
            $route = Route::getRoutes()->match(Request::create($path));
        } catch (Throwable) {
            return [404, null];
        }
        if (! in_array($route->getName(), ['site.page', 'site.amp'], true)) {
            return [200, null];
        }
        $p = trim($path, '/');
        $page = Page::where(fn ($q) => $q->where('path', $p)->orWhere('path', '/'.$p)->orWhere('path', $p.'/'))->first();

        return $page && $page->status === 'Published' ? [200, null] : [404, $page ? 'Page is a draft' : null];
    }
}
