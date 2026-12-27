<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Pages slower than config admin.slow_pages.ms are logged (Sheriff → Slow Pages) */
class LogSlowRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $start = defined('LARAVEL_START') ? LARAVEL_START : $request->server('REQUEST_TIME_FLOAT');
        $ms = $start ? (int) round((microtime(true) - $start) * 1000) : 0;
        $route = $request->route()?->getName();
        if (! $route || $ms < (int) config('admin.slow_pages.ms') || app()->runningUnitTests()) {
            return;
        }
        try {
            DB::table('slow_requests')->insert(['route' => $route, 'method' => $request->method(), 'path' => '/'.ltrim($request->path(), '/'), 'ms' => $ms,
                'user_id' => $request->user('web')?->id, 'created_at' => now()]);
        } catch (\Throwable) {
            // Never let logging break a page
        }
    }
}
