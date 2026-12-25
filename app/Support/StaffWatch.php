<?php

namespace App\Support;

use App\Models\AdminNotification;
use App\Models\SharedLoginAlert;
use App\Models\User;
use App\Models\UserSignIn;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Staff accounts in use from two places at once, and staff accounts nobody uses. */
class StaffWatch
{
    /** Accounts active from more than one IP address in the last N minutes (Log in as sessions left out): user => places. */
    public static function shared(): Collection
    {
        $since = now()->subMinutes((int) config('admin.shared_login_minutes'))->timestamp;
        $rows = DB::table('sessions')->whereNotNull('user_id')->whereNotNull('ip_address')->where('last_activity', '>=', $since)->get(['id', 'user_id', 'ip_address', 'user_agent', 'last_activity']);
        $impersonated = UserSignIn::whereNull('ended_at')->whereNotNull('impersonator_id')->whereIn('session_key', $rows->map(fn ($r) => hash('sha256', $r->id)))->pluck('session_key')->flip();

        return $rows->reject(fn ($r) => isset($impersonated[hash('sha256', $r->id)]))->groupBy('user_id')
            ->filter(fn ($g) => $g->pluck('ip_address')->unique()->count() > 1)
            ->map(fn ($g) => $g->sortByDesc('last_activity')->unique('ip_address')->map(fn ($r) => ['ip' => $r->ip_address, 'user_agent' => (string) $r->user_agent,
                'last_active' => date('c', $r->last_activity)])->values()->all());
    }

    /** Record and tell (the person and Sheriff) once a day per person. Returns how many alerts. */
    public static function alertShared(): int
    {
        $n = 0;
        foreach (self::shared() as $userId => $places) {
            if (SharedLoginAlert::where('user_id', $userId)->where('created_at', '>=', now()->subDay())->exists() || ! $u = User::find($userId)) {
                continue;
            }
            $alert = SharedLoginAlert::create(['user_id' => $userId, 'places' => $places, 'created_at' => now()]);
            $ips = collect($places)->pluck('ip')->implode(', ');
            AdminNotification::notify($u, 'shared-login', 'Your account is signed in from two places', 'Active from '.$ips.'. If one isn\'t you, change your password and sign out other places in My Profile.', route('admin.account.profile'));
            AdminNotification::notify(AdminNotification::appUsers('sheriff')->reject(fn ($x) => $x->is($u)), 'shared-login', $u->name.'\'s account is signed in from two places',
                'Active from '.$ips.' at the same time.', route('sheriff.shared-logins'));
            $n++;
        }

        return $n;
    }

    /** Active staff with no sign-in in the last N days (or never, and added more than N days ago). */
    public static function unused(): Collection
    {
        $cut = now()->subDays((int) config('admin.unused_staff_days'));

        return User::with('role')->where('active', true)
            ->where(fn ($q) => $q->where('last_login_at', '<', $cut)->orWhere(fn ($w) => $w->whereNull('last_login_at')->where('created_at', '<', $cut)))
            ->orderByRaw('last_login_at is not null')->orderBy('last_login_at')->get();
    }
}
