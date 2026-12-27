<?php

namespace App\Http\Middleware;

use App\Models\AllowedIp;
use App\Models\UserSignIn;
use App\Support\PasswordRules;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Before using the admin: a password that's too old (or was set by an administrator) is changed first, and someone
 * whose role requires two-step sign-in sets it up first. Only those pages (and signing out) open until then.
 * Skipped while using Log in as.
 */
class EnforceAccountSecurity
{
    /** Requests the page makes by itself: they don't count as someone using the admin */
    private const BACKGROUND = ['corral.customers.here', 'admin.notifications'];

    private const OPEN = ['admin.account.password', 'admin.account.password.*', 'admin.account.two-step', 'admin.account.two-step.*', 'admin.logout', 'admin.login-as.return', 'admin.notifications'];

    /** What a read-only role may still post: its own notifications and settings, and signing out */
    private const READ_ONLY_OPEN = ['admin.logout', 'admin.login-as.return', 'admin.notifications.*', 'admin.account.*', 'admin.settings*', 'corral.customers.open-reason.save'];

    public function handle(Request $request, Closure $next): Response
    {
        $u = Auth::guard('web')->user();
        // Sheriff → Allowed IPs: a signed-in session on an address that isn't allowed (any more) is signed out
        if ($u && ! AllowedIp::allows($u, $request->ip())) {
            UserSignIn::end($request, 'IP address not allowed');
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')->withErrors(['email' => 'You can\'t use the admin from this network ('.$request->ip().'). Use the office network or VPN.']);
        }
        // Idle sign-out: no activity for the role's minutes (Sheriff → Roles; else config admin.idle_minutes)
        if ($u && ! $request->session()->has('impersonator_id')) {
            $limit = (int) ($u->role?->idle_minutes ?: config('admin.idle_minutes'));
            $last = (int) $request->session()->get('last_active_at', 0);
            if ($limit > 0 && $last && time() - $last > $limit * 60) {
                UserSignIn::end($request, 'Signed out after '.$limit.' minutes idle');
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $request->expectsJson() ? response()->json(['signed_out' => true], 401)
                    : redirect()->route('admin.login')->withErrors(['email' => 'You were signed out after '.$limit.' minutes with no activity. Sign in again to keep going.']);
            }
            if (! Str::is(self::BACKGROUND, (string) $request->route()?->getName())) {
                $request->session()->put('last_active_at', time());
            }
        }
        if (! $u || $request->session()->has('impersonator_id') || Str::is(self::OPEN, (string) $request->route()?->getName())) {
            return $next($request);
        }
        if (PasswordRules::mustChange($u)) {
            return redirect()->route('admin.account.password');
        }
        if ($u->role?->require_two_step && ! $u->hasTwoStep()) {
            return redirect()->route('admin.account.two-step');
        }
        // Read-only roles (Sheriff → Roles, e.g. Auditor): can look at everything their apps show, change nothing
        if ($u->role?->read_only && ! $request->isMethodSafe() && ! Str::is(self::READ_ONLY_OPEN, (string) $request->route()?->getName())) {
            $msg = 'Your role ('.$u->role->name.') is read-only: nothing was changed.';

            return $request->expectsJson() ? response()->json(['message' => $msg], 403) : back()->withErrors(['read_only' => $msg])->with('status', $msg);
        }

        return $next($request);
    }
}
