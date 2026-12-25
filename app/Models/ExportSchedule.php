<?php

namespace App\Models;

use App\Support\BillingChoices;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** A saved Customer Search or saved Walker report emailed as a CSV on a schedule (Account → Scheduled Exports). */
class ExportSchedule extends Model
{
    public const FREQUENCIES = ['daily' => 'Every day', 'weekly' => 'Every week', 'monthly' => 'Every month'];

    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'last_sent_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function savedSearch(): BelongsTo
    {
        return $this->belongsTo(SavedSearch::class);
    }

    public function savedReport(): BelongsTo
    {
        return $this->belongsTo(SavedReport::class);
    }

    private static function tz(): string
    {
        return config('corral.text_hours.timezone');
    }

    /** The next time it goes out (UTC), from $after. */
    public function nextRun(?Carbon $after = null): Carbon
    {
        $after = ($after ?? now())->copy()->setTimezone(self::tz());
        $at = $after->copy()->setTime($this->hour, 0);
        $ok = fn (Carbon $d) => match ($this->frequency) {
            'weekly' => $d->dayOfWeekIso === (int) $this->weekday,
            'monthly' => $d->day === (int) $this->month_day,
            default => true,
        };
        for ($i = 0; $i < 62 && ($at->lte($after) || ! $ok($at)); $i++) {
            $at->addDay();
        }

        return $at->setTimezone('UTC');
    }

    /** Due: its time has come since it last went out (or since it was set up). */
    public function isDue(): bool
    {
        return $this->active && $this->nextRun($this->last_sent_at ?? $this->created_at)->lte(now());
    }

    /** The dates a report covers: the day, week or month before this send. */
    public function period(): array
    {
        $end = now()->setTimezone(self::tz())->subDay()->startOfDay();
        $start = match ($this->frequency) {
            'weekly' => $end->copy()->subDays(6), 'monthly' => $end->copy()->subMonthNoOverflow()->addDay(), default => $end->copy()
        };

        return [$start->toDateString(), $end->toDateString()];
    }

    public function scheduleLabel(): string
    {
        $time = Carbon::today()->setTime($this->hour, 0)->format('g A');

        return match ($this->frequency) {
            'weekly' => 'Every '.(self::WEEKDAYS[$this->weekday] ?? '').' at '.$time,
            'monthly' => ucfirst(BillingChoices::dayLabel((int) $this->month_day)).' of each month at '.$time,
            default => 'Every day at '.$time,
        }.' Central';
    }

    public function sourceName(): string
    {
        return $this->source === 'search' ? 'Customer Search: '.($this->savedSearch?->name ?? '(removed)') : 'Report: '.($this->savedReport?->name ?? '(removed)');
    }
}
