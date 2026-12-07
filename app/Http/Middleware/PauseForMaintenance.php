<?php

namespace App\Http\Middleware;

use App\Models\MaintenanceWindow;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** My Account and website sign-up during planned maintenance (Lando → Maintenance Mode): a "back soon" page instead. */
class PauseForMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        $m = MaintenanceWindow::current();
        if (! $m) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => $m->message, 'maintenance' => true], 503);
        }

        return response()->view('frontend.maintenance', ['m' => $m], 503)->header('Retry-After', $m->ends_at ? max(60, now()->diffInSeconds($m->ends_at)) : 1800);
    }
}
