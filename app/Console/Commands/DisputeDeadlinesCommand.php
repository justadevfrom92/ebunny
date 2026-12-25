<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\BillDispute;
use App\Models\User;

/** Daily: tell Leads once about each open bill dispute past its look-into-it-by date. */
class DisputeDeadlinesCommand extends TrackedCommand
{
    protected $signature = 'et:dispute-deadlines {--user= : ID of the admin who ran it}';

    protected $description = 'Tell Leads about bill disputes past their deadline';

    protected function work(): array
    {
        $leads = User::where('active', true)->get()->filter(fn ($u) => $u->isLead());
        $late = BillDispute::with('customer')->where('status', 'open')->where('due_by', '<', today())->whereNull('overdue_noticed_at')->get();
        foreach ($late as $d) {
            AdminNotification::notify($leads, 'dispute', 'Bill dispute #'.$d->id.' is past due', $d->customer->name.' · '.$d->customer->account.' · $'.number_format($d->amount, 2).' · due '.$d->due_by->format('n/j/Y'), route('corral.disputes'));
            $d->update(['overdue_noticed_at' => now()]);
        }

        return ['OK', $late->count() ? $late->count().' late '.str('dispute')->plural($late->count()).' sent to Leads.' : 'No late disputes.'];
    }
}
