<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A holiday (Sheriff → Holidays). With hold_texts, routine texts wait for the next day; with move_due_dates, a bill
 * due that day is due the next business day (not a weekend or another such holiday).
 */
class Holiday extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'hold_texts' => 'boolean', 'move_due_dates' => 'boolean'];
    }

    public static function holdsTexts(CarbonInterface $day): bool
    {
        return static::whereDate('date', $day->toDateString())->where('hold_texts', true)->exists();
    }

    public static function movesDueDate(CarbonInterface $day): bool
    {
        return static::whereDate('date', $day->toDateString())->where('move_due_dates', true)->exists();
    }

    /** The day itself, or the next day that isn't a weekend or a due-date holiday */
    public static function nextBusinessDay(CarbonInterface $day): Carbon
    {
        $d = Carbon::parse($day->toDateString());
        for ($i = 0; $i < 14 && ($d->isWeekend() || static::movesDueDate($d)); $i++) {
            $d->addDay();
        }

        return $d;
    }
}
