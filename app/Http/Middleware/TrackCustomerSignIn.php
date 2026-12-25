<?php

namespace App\Http\Middleware;

use App\Models\CustomerSignIn;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * My Account: keeps a row per sign-in (browser session) for Profile → Sign-In History, and ends a session
 * that was signed out from another device.
 */
class TrackCustomerSignIn
{
    public function handle(Request $request, Closure $next): Response
    {
        $c = $request->user('customer');
        if ($c && $request->hasSession()) {
            $id = $request->session()->getId();
            $row = CustomerSignIn::where('customer_id', $c->id)->where('session_id', $id)->first();
            if ($row?->signed_out_at) {
                Auth::guard('customer')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('myaccount.login')->with('status', 'You were signed out from another device.');
            }
            if (! $row) {
                CustomerSignIn::create(['customer_id' => $c->id, 'session_id' => $id, 'ip' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 300),
                    'created_at' => now(), 'last_seen_at' => now()]);
            } elseif (! $row->last_seen_at || $row->last_seen_at->lt(now()->subMinutes(5))) {
                $row->update(['last_seen_at' => now(), 'ip' => $request->ip()]);
            }
        }

        return $next($request);
    }
}
