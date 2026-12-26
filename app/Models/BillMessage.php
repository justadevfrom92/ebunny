<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** A one-line message printed on bills dated in its date range, for chosen ZIPs and plans (or everyone). */
class BillMessage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'zips' => 'array', 'plan_ids' => 'array', 'active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopePrinting(Builder $q, Carbon $day): Builder
    {
        return $q->where('active', true)->whereDate('starts_on', '<=', $day->toDateString())->whereDate('ends_on', '>=', $day->toDateString());
    }

    public function fits(Customer $c): bool
    {
        return (! $this->zips || in_array((string) $c->zip, $this->zips, true))
            && (! $this->plan_ids || in_array((int) $c->plan_id, array_map('intval', $this->plan_ids), true));
    }

    /** The message for a bill: the newest one whose range covers the bill date and that fits the customer */
    public static function forBill(Bill $b): ?self
    {
        return self::printing($b->billed_on)->latest('id')->get()->first(fn ($m) => $m->fits($b->customer));
    }

    /** How many live customers it reaches today */
    public function reach(): int
    {
        $q = Customer::whereIn('status', config('corral.weather_statuses'));
        if ($this->zips) {
            $q->whereIn('zip', $this->zips);
        }
        if ($this->plan_ids) {
            $q->whereIn('plan_id', $this->plan_ids);
        }

        return $q->count();
    }

    public function status(): array
    {
        return match (true) {
            ! $this->active => ['Off', ''],
            $this->ends_on->lt(today()) => ['Ended', ''],
            $this->starts_on->gt(today()) => ['Scheduled', 'warn'],
            default => ['Printing', 'ok'],
        };
    }
}
