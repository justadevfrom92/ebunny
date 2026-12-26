<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\Phonecall;
use App\Models\StaffShift;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Every 5 minutes: when everyone on shift right now and signed in is on a call, Leads get a "phones busy" notice,
 * at most once every config corral.phones_busy.every_minutes. The phone system doesn't send hold times or callers
 * waiting, so this goes by who's on a call, not by how long callers wait.
 */
class PhonesBusyCommand extends TrackedCommand
{
    protected $signature = 'et:phones-busy {--user= : ID of the admin who ran it}';

    protected $description = 'Tell Leads when everyone on shift is on a call';

    protected function work(): array
    {
        $cfg = config('corral.phones_busy');
        $now = now('America/Chicago');
        $hm = $now->format('H:i');
        $onShift = StaffShift::whereDate('day', $now->toDateString())->where('start_time', '<=', $hm)->where('end_time', '>', $hm)->pluck('user_id')->unique();
        $online = DB::table('sessions')->whereNotNull('user_id')->where('last_activity', '>=', now()->subMinutes(15)->timestamp)->pluck('user_id')->unique();
        $working = $onShift->intersect($online)->values();
        if ($working->count() < $cfg['min_staff']) {
            return ['OK', 'Fewer than '.$cfg['min_staff'].' on shift and signed in.'];
        }
        $onCall = Phonecall::whereIn('user_id', $working)->where('started_at', '>=', now()->subHours(3))->where('started_at', '<=', now())->get()
            ->filter(fn ($p) => $p->duration_sec ? $p->started_at->copy()->addSeconds($p->duration_sec)->gte(now()) : $p->started_at->gte(now()->subHour()))->pluck('user_id')->unique();
        if ($onCall->count() < $working->count()) {
            return ['OK', $onCall->count().' of '.$working->count().' on a call.'];
        }
        if (! Cache::add('phones-busy-alert', 1, now()->addMinutes($cfg['every_minutes']))) {
            return ['OK', 'All '.$working->count().' on a call; Leads were already told.'];
        }
        $leads = User::where('active', true)->get()->filter(fn ($u) => $u->isLead());
        AdminNotification::notify($leads, 'phones_busy', 'Phones busy: all '.$working->count().' on shift are on a call', 'Nobody on shift is free for the next caller. See who\'s on the Live Board.', route('corral.live-board'));

        return ['OK', 'All '.$working->count().' on a call; '.$leads->count().' Leads told.'];
    }
}
