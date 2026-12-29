<?php

namespace App\Support;

use App\Models\AdminNotification;
use App\Models\Holiday;
use App\Models\OnCallShift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * System alerts (failed backup, API failing, missed jobs, health check down) go to the Sheriff users as usual.
 * Outside business hours (config admin.on_call.hours) the person on call (Sheriff → On-Call) also gets an email
 * and a notification right away, even in their quiet hours.
 */
class OnCall
{
    public static function current(?Carbon $at = null): ?User
    {
        $day = ($at ?? now())->copy()->setTimezone(self::tz())->toDateString();

        return OnCallShift::with('user')->whereDate('starts_on', '<=', $day)->whereDate('ends_on', '>=', $day)->latest('id')->first()?->user;
    }

    public static function tz(): string
    {
        return (string) config('admin.on_call.timezone', 'America/Chicago');
    }

    public static function afterHours(?Carbon $at = null): bool
    {
        $t = ($at ?? now())->copy()->setTimezone(self::tz());
        [$start, $end] = config('admin.on_call.hours', [8, 18]);

        return ! in_array($t->dayOfWeekIso, config('admin.on_call.days', [1, 2, 3, 4, 5]), true) || $t->hour < $start || $t->hour >= $end
            || Holiday::whereDate('date', $t->toDateString())->exists();
    }

    public static function alert(iterable $users, string $kind, string $title, ?string $body = null, ?string $url = null): int
    {
        $n = AdminNotification::notify($users, $kind, $title, $body, $url);
        if (self::afterHours() && ($who = self::current()) && $who->active) {
            AdminNotification::create(['user_id' => $who->id, 'kind' => 'on_call', 'title' => mb_substr('On call: '.$title, 0, 200), 'body' => $body ? mb_substr($body, 0, 500) : null, 'url' => $url, 'created_at' => now()]);
            Mail::raw($title."\n\n".($body ?? '').($url ? "\n\n".$url : ''), fn ($m) => $m->to($who->email)->subject('[On call] '.$title));
            $n++;
        }

        return $n;
    }
}
