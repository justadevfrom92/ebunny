<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Days with no disconnect notices or disconnections (extreme weather, emergencies), everywhere or for some ZIPs (Caboose → Disconnect Holds) */
class DisconnectHold extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function zipList(): array
    {
        return array_values(array_filter(preg_split('/[\s,]+/', (string) $this->zips)));
    }

    public function covers(?string $zip): bool
    {
        return ! $this->zipList() || ($zip && collect($this->zipList())->contains(fn ($z) => str_starts_with($zip, $z)));
    }

    /** The hold covering this ZIP on this day, if any */
    public static function coveringDay(Carbon $day, ?string $zip): ?self
    {
        return self::whereDate('starts_on', '<=', $day)->whereDate('ends_on', '>=', $day)->get()->first(fn ($h) => $h->covers($zip));
    }

    /** The first day on or after $day that isn't on hold for this ZIP */
    public static function nextOpenDay(Carbon $day, ?string $zip): Carbon
    {
        $d = $day->copy();
        for ($i = 0; $i < 120 && ($h = self::coveringDay($d, $zip)); $i++) {
            $d = $h->ends_on->copy()->addDay();
        }

        return $d;
    }
}
