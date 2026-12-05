<?php

namespace App\Http\Middleware;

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
    private const OPEN = ['admin.account.password', 'admin.account.password.*', 'admin.account.two-step', 'admin.account.two-step.*', 'admin.logout', 'admin.login-as.return', 'admin.notifications'];

    public function handle(Request $request, Closure $next): Response
    {
        $u = Auth::guard('web')->user();
        if (! $u || $request->session()->has('impersonator_id') || Str::is(self::OPEN, (string) $request->route()?->getName())) {
            return $next($request);
        }
        if (PasswordRules::mustChange($u)) {
            return redirect()->route('admin.account.password');
        }
        if ($u->role?->require_two_step && ! $u->hasTwoStep()) {
            return redirect()->route('admin.account.two-step');
        }

        return $next($request);
    }
}
