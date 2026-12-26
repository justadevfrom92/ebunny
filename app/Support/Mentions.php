<?php

namespace App\Support;

use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * @mentions in account notes: "@Jordan Sampleton" (full name) or "@Jordan" (first name, when only one active coworker has it).
 * Each person mentioned gets a notification linking to the account's notes.
 */
class Mentions
{
    /** The active staff a note mentions */
    public static function find(string $body): Collection
    {
        if (! str_contains($body, '@')) {
            return collect();
        }
        $staff = User::where('active', true)->get();
        $low = mb_strtolower($body);

        return $staff->filter(function (User $u) use ($staff, $low) {
            $full = mb_strtolower($u->name);
            $first = mb_strtolower(Str::before($u->name, ' '));
            if (preg_match('/@'.preg_quote($full, '/').'\b/u', $low)) {
                return true;
            }

            // First name only: when no one else has it, and it isn't the start of someone's full name mentioned
            return preg_match('/@'.preg_quote($first, '/').'\b(?!\s+\w)/u', $low) && $staff->filter(fn ($o) => mb_strtolower(Str::before($o->name, ' ')) === $first)->count() === 1;
        })->values();
    }

    public static function notify(string $body, Customer $c, User $by): int
    {
        $people = self::find($body)->reject(fn ($u) => $u->is($by));
        if ($people->isNotEmpty()) {
            AdminNotification::notify($people, 'mention', $by->name.' mentioned you on '.$c->account, Str::limit($body, 160), route('corral.customers.show', $c).'#notes');
        }

        return $people->count();
    }
}
