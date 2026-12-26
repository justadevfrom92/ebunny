<?php

namespace App\Models;

use App\Support\TextHours;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A day the grid is expected to be busy (Rodeo → Peak Days). The day before, a text goes to Peak Perks members and customers who asked. */
class PeakDay extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day' => 'date', 'sent_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Customers with service on (in its ZIPs, when it has any) who are on Peak Perks or Peak Perks+ or turned on peak day alerts. */
    public function recipients(): Builder
    {
        $zips = WeatherNotice::parseZips((string) $this->zips);

        return Customer::whereIn('status', config('corral.weather_statuses'))
            ->where(fn ($q) => $q->where('peak_alerts', true)->orWhereHas('products', fn ($p) => $p->whereIn('product', ['Peak Perks', 'Peak Perks+'])->whereNull('removed_at')))
            ->when($zips, fn ($q) => $q->where(fn ($w) => collect($zips)->each(fn ($z) => $w->orWhere('zip', 'like', $z.'%'))));
    }

    /** "2 PM–7 PM" */
    public function hours(): string
    {
        return TextHours::hourLabel($this->start_hour).'–'.TextHours::hourLabel($this->end_hour);
    }
}
