<?php

namespace App\Http\Controllers\Backend\Lando;

use App\Http\Controllers\Controller;
use App\Support\ImageText;
use App\Support\LinkCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Lando → Website Checks: broken links on published pages, and images with no description */
class WebsiteCheckController extends Controller
{
    public function index(): View
    {
        $rows = DB::table('link_checks')->orderBy('url')->get();
        $broken = $rows->filter(fn ($r) => LinkCheck::broken($r->status, $r->error))->groupBy('url');

        return view('backend.lando.website-checks', ['broken' => $broken, 'checked' => $rows->pluck('url')->unique()->count(), 'at' => $rows->max('checked_at'),
            'images' => ImageText::report()]);
    }

    public function run(): RedirectResponse
    {
        $r = LinkCheck::run();

        return back()->with('status', 'Checked '.$r['links'].' links: '.($r['broken'] ? $r['broken'].' broken.' : 'none broken.'));
    }
}
