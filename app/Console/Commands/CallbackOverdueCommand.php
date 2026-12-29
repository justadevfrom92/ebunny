<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\Callback;
use App\Models\User;

/** Every 10 minutes: a call back still open past its promised time (config corral.callbacks.overdue_minutes) alerts whoever took it, or the Leads when nobody did. Once each. */
class CallbackOverdueCommand extends TrackedCommand
{
    protected $signature = 'et:callback-overdue {--user= : ID of the admin who ran it}';

    protected $description = 'Alert staff about call backs past their promised time';

    protected function work(): array
    {
        $leads = null;
        $n = 0;
        foreach (Callback::with(['customer', 'claimer'])->overdue()->whereNull('overdue_alerted_at')->get() as $cb) {
            $to = $cb->claimer && $cb->claimer->active ? collect([$cb->claimer]) : ($leads ??= User::where('active', true)->get()->filter(fn ($u) => $u->isLead()));
            AdminNotification::notify($to, 'callback', 'Call back #'.$cb->id.' is overdue', ($cb->customer?->name ?? 'Not on an account').' · '.$cb->phone.' · promised '.$cb->whenLabel().' · '.$cb->reason.($cb->claimer ? '' : ' · nobody has taken it'),
                route('corral.callbacks', ['show' => 'overdue']));
            $cb->update(['overdue_alerted_at' => now()]);
            $n++;
        }

        return ['OK', $n ? $n.' overdue call '.str('back')->plural($n).' flagged.' : 'No overdue call backs.'];
    }
}
