<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** A call back a customer (My Account) or staff (Corral) booked: Corral → Call Backs. */
class Callback extends Model
{
    public const OUTCOMES = ['done' => 'Called', 'no answer' => 'No answer', 'cancelled' => 'Cancelled'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['claimed_at' => 'datetime', 'overdue_alerted_at' => 'datetime', 'call_at' => 'datetime', 'call_until' => 'datetime', 'done_at' => 'datetime', 'fixed_asked_at' => 'datetime', 'fixed_answered_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function claimer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }

    /** Open and past the promised time by more than config corral.callbacks.overdue_minutes */
    public function scopeOverdue(Builder $q): Builder
    {
        // A window (My Account) is late once its end has passed; an exact time once it's this many minutes past
        $late = now()->subMinutes((int) config('corral.callbacks.overdue_minutes'));

        return $q->open()->where(fn ($w) => $w->where(fn ($x) => $x->whereNull('call_until')->where('call_at', '<', $late))->orWhere(fn ($x) => $x->whereNotNull('call_until')->where('call_until', '<', now())));
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->where('status', 'open');
    }

    /** Open and due within the next 30 minutes, or late */
    public function scopeDue(Builder $q): Builder
    {
        return $q->open()->where('call_at', '<=', now()->addMinutes(30));
    }

    public static function tz(): string
    {
        return config('corral.callbacks.timezone');
    }

    /** "Mon 12/8 at 10:30 AM Central" */
    public function whenLabel(): string
    {
        $at = $this->call_at->copy()->setTimezone(self::tz());

        return $this->call_until
            ? $at->format('D n/j').' between '.$at->format('g:i A').' and '.$this->call_until->copy()->setTimezone(self::tz())->format('g:i A').' Central'
            : $at->format('D n/j \a\t g:i A').' Central';
    }

    /** Call back windows on a day for My Account, ["10:00" => "10:00 AM – 12:00 PM"], skipping ones ending within 30 minutes */
    public static function windows(?string $day = null): Collection
    {
        $cfg = config('corral.callbacks');
        $len = (int) $cfg['window_minutes'];
        $out = collect();
        for ($m = $cfg['start'] * 60; $m + $len <= $cfg['end'] * 60; $m += $len) {
            $t = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
            $e = sprintf('%02d:%02d', intdiv($m + $len, 60), ($m + $len) % 60);
            if ($day && Carbon::parse($day.' '.$e, self::tz())->lt(now()->addMinutes(30))) {
                continue;
            }
            $out[$t] = Carbon::parse('2001-01-01 '.$t)->format('g:i A').' – '.Carbon::parse('2001-01-01 '.$e)->format('g:i A');
        }

        return $out;
    }

    /** Days that can be booked: [Y-m-d => "Mon, Dec 8"] (business days from tomorrow, or today if slots remain) */
    public static function days(): array
    {
        $cfg = config('corral.callbacks');
        $out = [];
        $d = now(self::tz())->startOfDay();
        for ($i = 0; $i <= $cfg['ahead']; $i++, $d->addDay()) {
            if (in_array($d->dayOfWeekIso, $cfg['days'], true) && ! Holiday::whereDate('date', $d->toDateString())->exists() && (self::slots($d->toDateString())->isNotEmpty() || self::windows($d->toDateString())->isNotEmpty())) {
                $out[$d->toDateString()] = $d->format('D, M j');
            }
        }

        return $out;
    }

    /** Times on a day, ["10:30" => "10:30 AM"], skipping ones already past (30 minutes' notice) */
    public static function slots(?string $day = null): Collection
    {
        $cfg = config('corral.callbacks');
        $out = collect();
        for ($m = $cfg['start'] * 60; $m < $cfg['end'] * 60; $m += $cfg['step']) {
            $t = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
            if ($day && Carbon::parse($day.' '.$t, self::tz())->lt(now()->addMinutes(30))) {
                continue;
            }
            $out[$t] = Carbon::parse('2001-01-01 '.$t)->format('g:i A');
        }

        return $out;
    }

    /** A bookable day and time, in UTC, or null */
    public static function at(string $day, string $time): ?Carbon
    {
        return array_key_exists($day, self::days()) && self::slots($day)->has($time) ? Carbon::parse($day.' '.$time, self::tz())->utc() : null;
    }
}
