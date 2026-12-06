<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Symfony\Component\HttpFoundation\IpUtils;

/** An office or VPN address (or range) staff may sign in to the admin from (Sheriff → Allowed IPs). */
class AllowedIp extends Model
{
    protected $guarded = ['id'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Is the list on (it has entries)? */
    public static function active(): bool
    {
        return self::query()->exists();
    }

    /** Can $user use the admin from $ip? Always while the list is empty, or if they're allowed anywhere. */
    public static function allows(User $user, ?string $ip): bool
    {
        if ($user->ip_anywhere || ! self::active()) {
            return true;
        }

        return $ip !== null && IpUtils::checkIp($ip, self::pluck('range')->all());
    }

    /** Is "203.0.113.10" or "203.0.113.0/24" a real address or range? */
    public static function valid(string $range): bool
    {
        [$ip, $bits] = array_pad(explode('/', trim($range), 2), 2, null);
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        $max = str_contains($ip, ':') ? 128 : 32;

        return $bits === null || (ctype_digit($bits) && (int) $bits >= 8 && (int) $bits <= $max);
    }
}
