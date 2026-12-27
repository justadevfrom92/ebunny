<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Who has a customer account open right now (Corral account page). The page checks in every 30 seconds while
 * it's open; anyone not heard from in config corral.presence_seconds is gone.
 */
class AccountPresence
{
    /** Note that $u has the account open, and return the coworkers who also do: [[name, since], …] */
    public static function here(Customer $c, User $u): array
    {
        $key = 'presence.'.$c->id;
        $ttl = (int) config('corral.presence_seconds', 75);

        return Cache::lock($key.'.lock', 3)->block(2, function () use ($key, $u, $ttl) {
            $all = collect(Cache::get($key, []))->filter(fn ($p) => $p['seen'] >= now()->timestamp - $ttl);
            $all[$u->id] = ['name' => $u->name, 'since' => $all[$u->id]['since'] ?? now()->timestamp, 'seen' => now()->timestamp];
            Cache::put($key, $all->all(), $ttl * 2);

            return $all->except($u->id)->map(fn ($p) => [$p['name'], (int) $p['since']])->values()->all();
        });
    }

    /** The account was closed (page left): drop $u right away */
    public static function leave(Customer $c, User $u): void
    {
        $key = 'presence.'.$c->id;
        Cache::put($key, collect(Cache::get($key, []))->except($u->id)->all(), (int) config('corral.presence_seconds', 75) * 2);
    }

    /** "Morgan P. (since 2:14 PM)" style text for the banner */
    public static function label(array $others): string
    {
        return collect($others)->map(fn ($o) => $o[0].' (since '.now()->setTimestamp($o[1])->setTimezone('America/Chicago')->format('g:i A').')')->implode(', ');
    }
}
