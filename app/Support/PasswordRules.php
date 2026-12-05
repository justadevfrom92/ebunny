<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * Employee password rules (config/admin.php → passwords): a minimum length with letters and numbers, none of
 * their last few passwords again, and a new one after so many days.
 */
class PasswordRules
{
    /** Validation rules for a new password ($user: whose, for the reuse check; null for a new employee). */
    public static function rules(?User $user = null): array
    {
        $c = config('admin.passwords');

        return [Password::min($c['min_length'])->letters()->numbers(), function (string $attr, mixed $value, Closure $fail) use ($user, $c) {
            if ($user && self::wasRecent($user, (string) $value)) {
                $fail('Pick a password you haven\'t used before (not one of your last '.$c['remember'].').');
            }
        }];
    }

    /** One of their last N passwords (their current one included)? */
    public static function wasRecent(User $user, string $plain): bool
    {
        $hashes = DB::table('password_histories')->where('user_id', $user->id)->latest('id')->limit(config('admin.passwords.remember'))->pluck('password');
        foreach ($hashes->push($user->getAuthPassword())->unique() as $hash) {
            if ($hash && Hash::check($plain, $hash)) {
                return true;
            }
        }

        return false;
    }

    /** Called whenever an employee's password changes: remember it, and when. */
    public static function record(User $user): void
    {
        DB::table('password_histories')->insert(['user_id' => $user->id, 'password' => $user->getAuthPassword(), 'created_at' => now()]);
        $keep = DB::table('password_histories')->where('user_id', $user->id)->latest('id')->limit(config('admin.passwords.remember'))->pluck('id');
        DB::table('password_histories')->where('user_id', $user->id)->whereNotIn('id', $keep)->delete();
    }

    /** The date their password has to be changed by (null: no expiry set). */
    public static function expiresOn(User $user): ?Carbon
    {
        $days = (int) config('admin.passwords.max_age_days');

        return $days && $user->password_changed_at ? $user->password_changed_at->copy()->addDays($days) : null;
    }

    /** Must they set a new password before using the admin? (Too old, or an administrator set it for them.) */
    public static function mustChange(User $user): bool
    {
        return ! $user->password_changed_at || ($e = self::expiresOn($user)) && $e->isPast();
    }

    /** "At least 12 characters with letters and numbers, not one of your last 5. Change it every 90 days." */
    public static function describe(): string
    {
        $c = config('admin.passwords');

        return 'At least '.$c['min_length'].' characters with letters and numbers, not one of your last '.$c['remember'].'.'
            .($c['max_age_days'] ? ' Passwords need changing every '.$c['max_age_days'].' days.' : '');
    }
}
