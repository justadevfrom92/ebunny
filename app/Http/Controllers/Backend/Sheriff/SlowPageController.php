<?php

namespace App\Http\Controllers\Backend\Sheriff;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Sheriff → Slow Pages: pages that took longer than config admin.slow_pages.ms, worst first */
class SlowPageController extends Controller
{
    public const RANGES = [1 => 'Last 24 hours', 7 => 'Last 7 days', 30 => 'Last 30 days'];

    public function index(Request $request): View
    {
        $days = array_key_exists((int) $request->query('days'), self::RANGES) ? (int) $request->query('days') : 7;
        $from = now()->subDays($days);
        $pages = DB::table('slow_requests')->where('created_at', '>=', $from)
            ->selectRaw('route, count(*) as hits, round(avg(ms)) as avg_ms, max(ms) as max_ms, max(created_at) as last_at')
            ->groupBy('route')->orderByDesc('hits')->orderByDesc('max_ms')->paginate(10, ['*'], 'pages')->withQueryString();
        $recent = DB::table('slow_requests as s')->leftJoin('users as u', 'u.id', '=', 's.user_id')->where('s.created_at', '>=', $from)
            ->select('s.*', 'u.name as staff')->orderByDesc('s.id')->paginate(10, ['*'], 'recent')->withQueryString();

        return view('backend.sheriff.slow-pages', ['days' => $days, 'pages' => $pages, 'recent' => $recent]);
    }
}
