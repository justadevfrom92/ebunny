<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\Callback;
use App\Models\StaffShift;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Every 5 minutes: a call back whose time (or window) has started and that nobody took goes to a staff member on shift
 * now (Account → Schedule) who has Corral, isn't Away, and has the fewest open call backs. It shows on their My Work.
 */
class CallbackWindowsCommand extends TrackedCommand
{
    protected $signature = 'et:callback-windows {--user= : ID of the admin who ran it}';

    protected $description = 'Hand call backs that are starting to a staff member on shift';

    protected function work(): array
    {
        if (! config('corral.callbacks.assign_on_shift')) {
            return ['Skipped', 'Handing call backs to staff on shift is turned off (config corral.callbacks.assign_on_shift).'];
        }
        $due = Callback::with('customer')->open()->whereNull('claimed_by')->where('call_at', '<=', now())->orderBy('call_at')->get();
        if ($due->isEmpty()) {
            return ['OK', 'No call backs waiting for someone.'];
        }
        $now = Carbon::now(Callback::tz());
        $onShift = StaffShift::whereDate('day', $now->toDateString())->where('start_time', '<=', $now->format('H:i'))->where('end_time', '>', $now->format('H:i'))->pluck('user_id');
        $staff = User::whereIn('id', $onShift)->where('active', true)->get()->filter(fn ($u) => $u->hasPerm('corral') && ! $u->skipsAutoAssign())->values();
        if ($staff->isEmpty()) {
            return ['Warning', $due->count().' call '.str('back')->plural($due->count()).' waiting, but nobody with Corral is on shift now.'];
        }
        $load = Callback::open()->whereIn('claimed_by', $staff->pluck('id'))->selectRaw('claimed_by, count(*) n')->groupBy('claimed_by')->pluck('n', 'claimed_by');
        $n = 0;
        foreach ($due as $cb) {
            $to = $staff->sortBy(fn ($u) => [(int) ($load[$u->id] ?? 0), $u->id])->first();
            $cb->update(['claimed_by' => $to->id, 'claimed_at' => now()]);
            $load[$to->id] = (int) ($load[$to->id] ?? 0) + 1;
            AdminNotification::notify(collect([$to]), 'callback', 'Call back #'.$cb->id.' is yours now', $cb->customer?->name.' · '.$cb->phone.' · '.$cb->whenLabel().' · '.$cb->reason, route('admin.account.work').'#callbacks');
            $n++;
        }

        return ['OK', $n.' call '.str('back')->plural($n).' handed to staff on shift.'];
    }
}
