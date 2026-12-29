<?php

namespace App\Support;

use App\Models\ContentBlock;
use App\Models\EmailTemplate;
use App\Models\Page;
use Illuminate\Support\Facades\Route;

/**
 * Every image needs a description (its alt text). Saved HTML is refused when an <img> has none
 * (App\Rules\ImagesDescribed), and anything drawn on the website or in an email leaves out an image
 * that still has none (clean()). Lando → Image Descriptions lists any that are left.
 */
class ImageText
{
    private const IMG = '/<img\b[^>]*>/i';

    /** The <img> tags in $html that have no description */
    public static function missing(?string $html): array
    {
        preg_match_all(self::IMG, (string) $html, $m);

        return array_values(array_filter($m[0], fn ($tag) => self::alt($tag) === ''));
    }

    public static function alt(string $tag): string
    {
        return preg_match('/\balt\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $a) ? trim(html_entity_decode($a[2] ?? $a[3] ?? $a[4] ?? '')) : '';
    }

    public static function src(string $tag): string
    {
        return preg_match('/\bsrc\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $a) ? ($a[2] ?: $a[3]) : '';
    }

    /** $html with every image that has no description taken out */
    public static function clean(string $html): string
    {
        return stripos($html, '<img') === false ? $html : preg_replace_callback(self::IMG, fn ($m) => self::alt($m[0]) === '' ? '' : $m[0], $html);
    }

    /**
     * Saved HTML everywhere that has an image with no description: [where, name, edit url, src].
     * Covers content blocks, page head content, email templates and parts, PDF templates and parts, landing pages.
     */
    public static function report(): array
    {
        $rows = [];
        $add = function (string $where, $items, string $field, callable $name, ?callable $url) use (&$rows) {
            foreach ($items as $it) {
                foreach (self::missing($it->{$field}) as $tag) {
                    $rows[] = ['where' => $where, 'name' => $name($it), 'url' => $url ? $url($it) : null, 'src' => self::src($tag)];
                }
            }
        };
        $has = fn ($q, $f) => $q->where($f, 'like', '%<img%')->get();
        $add('Content Block', $has(ContentBlock::query(), 'html'), 'html', fn ($b) => '#'.$b->id.' '.$b->name, fn ($b) => self::route('lando.blocks.edit', $b));
        $add('Page Head', $has(Page::query(), 'head_content'), 'head_content', fn ($p) => '#'.$p->id.' '.$p->path, fn ($p) => self::route('lando.pages.edit', $p));
        $add('Email Template', $has(EmailTemplate::query(), 'body'), 'body', fn ($t) => '#'.$t->id.' '.$t->name, null);
        $add('Email Template (Spanish)', $has(EmailTemplate::query(), 'body_es'), 'body_es', fn ($t) => '#'.$t->id.' '.$t->name, null);
        foreach (['EmailPart' => 'html', 'PdfTemplate' => 'body', 'PdfPart' => 'body', 'CampaignLanding' => 'body'] as $model => $field) {
            $cls = 'App\\Models\\'.$model;
            if (class_exists($cls)) {
                $add(preg_replace('/(?<!^)[A-Z]/', ' $0', $model), $has($cls::query(), $field), $field, fn ($x) => '#'.$x->id.' '.($x->name ?? $x->title ?? ''), null);
            }
        }

        return $rows;
    }

    private static function route(string $name, $model): ?string
    {
        return Route::has($name) ? route($name, $model) : null;
    }
}
