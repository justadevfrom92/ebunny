<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A heat, freeze or storm heads-up sent to customers in some ZIP codes (Rodeo → Weather Notices). */
class WeatherNotice extends Model
{
    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** "77002, 787" → ['77002', '787'] (a 3-digit entry covers every ZIP starting with it) */
    public static function parseZips(string $zips): array
    {
        return array_values(array_unique(array_filter(preg_split('/[\s,]+/', $zips), fn ($z) => preg_match('/^\d{3,5}$/', $z))));
    }

    /** Customers whose service is on in those ZIPs */
    public static function recipients(array $zips): Builder
    {
        return Customer::whereIn('status', config('corral.weather_statuses'))
            ->where(fn ($q) => collect($zips)->each(fn ($z) => $q->orWhere('zip', 'like', $z.'%')));
    }

    public function kindLabel(): string
    {
        return config('corral.weather_notices.'.$this->kind.'.0') ?? ucfirst($this->kind);
    }
}
