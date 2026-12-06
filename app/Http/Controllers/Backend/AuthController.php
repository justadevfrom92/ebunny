<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\AllowedIp;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserSignIn;
use App\Support\History;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function show(): View
    {
        return view('backend.auth.login', ['testUsers' => self::testUsers()]);
    }

    /** The sample admins offered for one-click sign-in while testing (none in production). */
    public static function testUsers()
    {
        return config('admin.test_logins') ? User::with('role')->where('active', true)->where('email', 'like', '%@example.com')->orderBy('id')->get() : collect();
    }

    /** Testing only: sign in as a sample admin, or switch to another one, without a password. */
    public function testLogin(Request $request, User $user): RedirectResponse
    {
        abort_unless(config('admin.test_logins') && $user->active && str_ends_with($user->email, '@example.com'), 404);
        if (! AllowedIp::allows($user, $request->ip())) {
            return redirect()->route('admin.login')->withErrors(['email' => 'You can\'t sign in to the admin from this network ('.$request->ip().').']);
        }
        if (Auth::check()) {
            History::record(['model' => 'AdminLogin_model', 'group' => 'Logins', 'record_id' => Auth::id(), 'action' => 'logged', 'summary' => 'Switched to test user '.$user->name]);
        }
        UserSignIn::end($request, 'Switched to '.$user->name);
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget('impersonator_id');
        UserSignIn::start($request, $user, 'test');
        $user->forceFill(['last_login_at' => now()])->save();
        History::record(['model' => 'AdminLogin_model', 'group' => 'Logins', 'record_id' => $user->id, 'action' => 'logged', 'summary' => 'Signed in to the admin as a test user']);

        return redirect()->route('admin.launcher')->with('status', 'Signed in as '.$user->name.' ('.($user->role?->name ?? 'no role').').');
    }

    /** Also receives the website's Admin prompt, which posts here in a new tab. */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Check the password without signing in yet: a blocked device or two-step sign-in may still stop it
        if (! Auth::validate($credentials + ['active' => true])) {
            throw ValidationException::withMessages([
                'email' => 'That email and password do not match an active account.',
            ])->redirectTo(route('admin.login'));
        }
        $user = Auth::getLastAttempted();

        // A device the person blocked (My Profile → Signed In On) can't sign in to their account
        if (UserBlock::blocks($user, $request)) {
            History::record(['model' => 'AdminLogin_model', 'group' => 'Logins', 'record_id' => $user->id, 'action' => 'logged', 'summary' => 'Sign-in refused: blocked device '.$request->ip()]);
            throw ValidationException::withMessages(['email' => 'This device was blocked from signing in to that account. Ask an administrator if you think this is wrong.'])->redirectTo(route('admin.login'));
        }

        // Sheriff → Allowed IPs: only from the office / VPN addresses, unless they may sign in from anywhere
        if (! AllowedIp::allows($user, $request->ip())) {
            History::record(['model' => 'AdminLogin_model', 'group' => 'Logins', 'record_id' => $user->id, 'action' => 'logged', 'summary' => 'Sign-in refused: IP address '.$request->ip().' is not allowed']);
            throw ValidationException::withMessages(['email' => 'You can\'t sign in to the admin from this network ('.$request->ip().'). Use the office network or VPN, or ask an administrator.'])->redirectTo(route('admin.login'));
        }

        // Two-step sign-in: the password was right; now the code from their app (Account → Two-Step Sign-in)
        if ($user->hasTwoStep()) {
            $request->session()->put('two_step', ['id' => $user->id, 'remember' => $request->boolean('remember'), 'at' => now()->timestamp]);

            return redirect()->route('admin.login.two-step');
        }

        return $this->finishSignIn($request, $user, $request->boolean('remember'));
    }

    /** Signed in: a fresh session, the sign-in recorded, then where they were going (or their start page). */
    private function finishSignIn(Request $request, User $user, bool $remember, string $how = 'password'): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->forget(['impersonator_id', 'two_step']);
        // Sign-in alert: a browser and IP address this account hasn't signed in from before
        $known = UserSignIn::where('user_id', $user->id)->exists();
        $seen = UserSignIn::where('user_id', $user->id)->where('ip', $request->ip())->where('user_agent', (string) $request->userAgent())->exists();
        $signIn = UserSignIn::start($request, $user);
        if ($known && ! $seen) {
            AdminNotification::notify($user, 'security', 'New sign-in to your account: '.$signIn->browser(),
                $signIn->browser().' at '.$request->ip().' · '.now()->format('n/j/Y g:i A').'. Not you? Open it to sign it out or block it, and change your password.',
                route('admin.account.device', $signIn));
        }
        $user->forceFill(['last_login_at' => now()])->save();
        History::record(['model' => 'AdminLogin_model', 'group' => 'Logins', 'record_id' => $user->id,
            'action' => 'logged', 'summary' => 'Signed in to the admin'.($how === 'two_step' ? ' (two-step)' : '').($known && ! $seen ? ' from a new browser or IP address' : ''), 'data' => ['user_agent' => substr((string) $request->userAgent(), 0, 250)]]);

        // Only go back to an admin page (not a My Account page left over in the session)
        $intended = (string) $request->session()->pull('url.intended');

        return redirect(str_starts_with($intended, url('admin')) && rtrim($intended, '/') !== url('admin') ? $intended : $user->startUrl());
    }

    /** Two-step sign-in: the page asking for the code (only right after a correct password, for 10 minutes). */
    public function twoStepForm(Request $request): View|RedirectResponse
    {
        $p = $request->session()->get('two_step');
        if (! $p || $p['at'] < now()->subMinutes(10)->timestamp) {
            return redirect()->route('admin.login')->withErrors(['email' => 'Sign in again.']);
        }

        return view('backend.auth.two-step', ['user' => User::find($p['id'])]);
    }

    public function twoStep(Request $request): RedirectResponse
    {
        $p = $request->session()->get('two_step');
        $user = $p && $p['at'] >= now()->subMinutes(10)->timestamp ? User::where('active', true)->find($p['id']) : null;
        if (! $user) {
            $request->session()->forget('two_step');

            return redirect()->route('admin.login')->withErrors(['email' => 'Sign in again.']);
        }
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        if (! $user->passesTwoStep($code)) {
            History::record(['model' => 'AdminLogin_model', 'group' => 'Logins', 'record_id' => $user->id, 'action' => 'logged', 'summary' => 'Two-step code wrong']);

            return back()->withErrors(['code' => 'That code didn\'t work. Use the 6-digit code your app shows now, or one of your backup codes.']);
        }

        return $this->finishSignIn($request, $user, (bool) $p['remember'], 'two_step');
    }

    /** End "Log in as": switch back to the person who started it. */
    public function returnToSelf(Request $request): RedirectResponse
    {
        $original = User::where('active', true)->find($request->session()->get('impersonator_id'));
        abort_unless($original, 404);
        $was = $request->user();
        History::record(['model' => 'AdminLogin_model', 'group' => 'Logins', 'record_id' => $was->id, 'action' => 'logged', 'summary' => 'Log in as ended; back to '.$original->name]);
        UserSignIn::end($request, 'Log in as ended');
        Auth::login($original);
        $request->session()->regenerate();
        $request->session()->forget('impersonator_id');
        UserSignIn::start($request, $original, 'back_from_log_in_as');
        History::record(['model' => 'AdminLogin_model', 'group' => 'Logins', 'record_id' => $original->id, 'action' => 'logged', 'summary' => 'Back from logging in as '.$was->name]);

        return redirect()->route('sheriff.users.show', $was)->with('status', 'Back to '.$original->name.'.');
    }

    public function logout(Request $request): RedirectResponse
    {
        History::record(['model' => 'AdminLogin_model', 'group' => 'Logins', 'record_id' => $request->user()->id,
            'action' => 'logged', 'summary' => 'Signed out of the admin']);
        UserSignIn::end($request, 'Signed out');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('status', 'Signed out.');
    }
}
