<?php

namespace App\Models;

use App\Models\Concerns\RecordsHistory;
use App\Support\AdminApps;
use App\Support\PasswordRules;
use App\Support\TwoStep;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

#[Fillable(['name', 'email', 'password', 'role_id', 'active', 'last_login_at', 'employee_id', 'title', 'department', 'manager_id', 'phone_ext', 'location', 'hired_on', 'company', 'access_ends_on', 'extra_perms', 'denied_perms', 'access_note', 'notification_prefs', 'availability', 'out_until', 'out_note', 'start_page', 'signature', 'password_changed_at', 'ip_anywhere', 'ip_anywhere_reason', 'quiet_start', 'quiet_end', 'languages'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, RecordsHistory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
            'languages' => 'array',
            'hired_on' => 'date',
            'access_ends_on' => 'date',
            'extra_perms' => 'array',
            'notification_prefs' => 'array',
            'denied_perms' => 'array',
            'out_until' => 'date',
            'ip_anywhere' => 'boolean',
            'password_changed_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function bookmarks(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'bookmarks')->withTimestamps();
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /** People who report to this person (or, for a 3rd-party user's contact, the users they look after). */
    public function reports(): HasMany
    {
        return $this->hasMany(User::class, 'manager_id');
    }

    /** "3 years, 2 months" since hired_on. */
    public function tenure(): ?string
    {
        if (! $this->hired_on || $this->hired_on->isFuture()) {
            return null;
        }
        $d = $this->hired_on->diff(now());

        return trim(($d->y ? $d->y.' '.str('year')->plural($d->y).' ' : '').($d->m ? $d->m.' '.str('month')->plural($d->m) : ($d->y ? '' : 'under a month')));
    }

    /** Every app and right this person has. */
    public function perms(): array
    {
        $all = array_merge(array_keys(AdminApps::all()), array_keys(config('admin.permissions')));

        return array_values(array_filter($all, fn ($p) => $this->hasPerm($p)));
    }

    /**
     * Log in as: allowed for someone with Sheriff, for an active person other than themselves,
     * and only when the target has nothing the signed-in person lacks (no gaining access that way).
     * Returns null when allowed, or the reason it isn't.
     */
    public function cannotLogInAs(User $target): ?string
    {
        return match (true) {
            ! $this->hasPerm('sheriff') => 'Needs Sheriff.',
            $this->is($target) => 'This is you.',
            ! $target->active => 'Their sign-in is disabled.',
            (bool) array_diff($target->perms(), $this->perms()) => 'They have access you don\'t ('.collect(array_diff($target->perms(), $this->perms()))->map(fn ($p) => AdminApps::get($p)['name'] ?? ucfirst($p))->implode(', ').').',
            default => null,
        };
    }

    /**
     * True when this person may use an admin app (corral, lando, …) or a right (delete, refunds…):
     * their role grants it or it was added for them, and it wasn't taken away from them.
     */
    /** Whether this person wants a kind of notification (all kinds are on until they turn one off in Settings). */
    public function wantsNotification(string $kind): bool
    {
        return ($this->notification_prefs[$kind] ?? true) !== false;
    }

    /** Notifications that have arrived (ones held for quiet hours arrive when the quiet hours end). */
    public function adminNotifications(): HasMany
    {
        return $this->hasMany(AdminNotification::class)->where('created_at', '<=', now())->latest('created_at')->latest('id');
    }

    /** During your quiet hours: when they end (Central time); otherwise null. */
    public function quietUntil(?Carbon $at = null): ?Carbon
    {
        if ($this->quiet_start === null || $this->quiet_end === null || $this->quiet_start === $this->quiet_end) {
            return null;
        }
        $now = ($at ?? now())->copy()->setTimezone(config('corral.text_hours.timezone'));
        $h = $now->hour;
        $inside = $this->quiet_start < $this->quiet_end ? ($h >= $this->quiet_start && $h < $this->quiet_end) : ($h >= $this->quiet_start || $h < $this->quiet_end);
        if (! $inside) {
            return null;
        }
        $end = $now->copy()->setTime($this->quiet_end, 0);

        return ($end->lte($now) ? $end->addDay() : $end)->setTimezone('UTC');
    }

    public function quietLabel(): ?string
    {
        if ($this->quiet_start === null || $this->quiet_end === null || $this->quiet_start === $this->quiet_end) {
            return null;
        }
        $f = fn ($h) => Carbon::today()->setTime($h, 0)->format('g A');

        return $f($this->quiet_start).' to '.$f($this->quiet_end).' Central';
    }

    public function hasPerm(string $perm): bool
    {
        if (! $this->active || in_array($perm, $this->denied_perms ?? [], true)) {
            return false;
        }

        return in_array($perm, $this->role?->perms ?? [], true) || in_array($perm, $this->extra_perms ?? [], true);
    }

    /** A changed password is remembered (no reuse) and dated (it expires). Set by an administrator, they change it at next sign-in. */
    protected static function booted(): void
    {
        static::saving(function (User $u) {
            if ($u->isDirty('password') && ! $u->isDirty('password_changed_at')) {
                $u->password_changed_at = now();
            }
        });
        static::saved(function (User $u) {
            if ($u->wasChanged('password') || $u->wasRecentlyCreated) {
                PasswordRules::record($u);
            }
        });
    }

    /** Two-step sign-in is on: a code from their authenticator app (or a backup code) is asked for after the password. */
    public function hasTwoStep(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret;
    }

    /** A 6-digit app code, or one of their backup codes (used up when it works). */
    public function passesTwoStep(string $code): bool
    {
        if (! $this->hasTwoStep()) {
            return false;
        }
        if (TwoStep::verify($this->two_factor_secret, $code)) {
            return true;
        }
        $code = strtoupper(trim($code));
        foreach ($this->two_factor_recovery_codes ?? [] as $i => $hash) {
            if (Hash::check($code, $hash)) {
                $left = $this->two_factor_recovery_codes;
                unset($left[$i]);
                $this->forceFill(['two_factor_recovery_codes' => array_values($left)])->save();

                return true;
            }
        }

        return false;
    }

    /** Backup codes not used yet. */
    public function backupCodesLeft(): int
    {
        return count($this->two_factor_recovery_codes ?? []);
    }

    public const AVAILABILITY = ['available' => ['Available', 'ok'], 'busy' => ['Busy', 'warn'], 'away' => ['Away', 'warn'], 'out' => ['Out of Office', 'bad']];

    /** The key to show (an "out" past its return date shows as available). */
    public function availabilityKey(): string
    {
        return $this->isOut() ? 'out' : (in_array($this->availability, ['busy', 'away'], true) ? $this->availability : 'available');
    }

    /** Ticket auto-assign passes over them right now (config corral.tickets.auto_assign_skip). */
    public function skipsAutoAssign(): bool
    {
        return in_array($this->availabilityKey(), config('corral.tickets.auto_assign_skip', ['away', 'out']), true);
    }

    /** Out of office now (an "out" that has passed its return date counts as back). */
    public function isOut(): bool
    {
        return $this->availability === 'out' && (! $this->out_until || $this->out_until->gte(today()));
    }

    /** "Available", "Busy" or "Out of Office until 12/1". */
    public function availabilityLabel(): string
    {
        if ($this->availability === 'out' && ! $this->isOut()) {
            return 'Available';
        }

        return (self::AVAILABILITY[$this->availability][0] ?? 'Available').($this->isOut() && $this->out_until ? ' until '.$this->out_until->format('n/j') : '');
    }

    /** The page to open after signing in: their chosen app (if they can still open it), the Account app, or the Admin home. */
    public function startUrl(): string
    {
        return match (true) {
            $this->start_page === 'account' => route('admin.account.profile'),
            $this->start_page && $this->hasPerm($this->start_page) && ($app = AdminApps::get($this->start_page)) => $app['url'],
            default => route('admin.launcher'),
        };
    }

    /** A Customer Service Lead (or Administrator): approves changes on Friends & Family accounts. */
    public function isLead(): bool
    {
        return $this->active && in_array($this->role?->name, config('corral.lead_roles', []), true);
    }

    /** How this person's access differs from their role: [perm => 'added' | 'removed']. */
    public function accessChanges(): array
    {
        return array_fill_keys($this->extra_perms ?? [], 'added') + array_fill_keys($this->denied_perms ?? [], 'removed');
    }

    /** The admin apps (built-in and custom) this user can open, keyed by app key. */
    public function apps(): array
    {
        return array_filter(AdminApps::all(), fn ($app, $key) => $this->hasPerm($key), ARRAY_FILTER_USE_BOTH);
    }

    public function initials(): string
    {
        return collect(explode(' ', $this->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('');
    }

    /** Languages this person speaks with customers (Sheriff → Staff Directory); English when none are set */
    public function speaks(?string $language): bool
    {
        return in_array($language ?: 'English', $this->languages ?: ['English'], true);
    }
}
