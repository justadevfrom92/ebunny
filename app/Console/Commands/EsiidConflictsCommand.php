<?php

namespace App\Console\Commands;

use App\Models\WorkItem;
use App\Support\EsiidConflicts;

/** Daily: each pending enrollment with an ESIID conflict goes to the ESIID Conflicts work queue (once while it's open). */
class EsiidConflictsCommand extends TrackedCommand
{
    protected $signature = 'et:esiid-conflicts {--user= : ID of the admin who ran it}';

    protected $description = 'Find pending enrollments with a switch hold or a second account on the ESIID';

    protected function work(): array
    {
        $new = 0;
        $rows = EsiidConflicts::all();
        foreach ($rows->groupBy(fn ($r) => $r['customer']->id) as $list) {
            $c = $list->first()['customer'];
            $item = WorkItem::firstOrCreate(['queue' => 'esiid-conflicts', 'customer_id' => $c->id, 'resolved_at' => null], ['summary' => 'ESIID '.$c->esiid.': '.$list->pluck('detail')->implode(' · ')]);
            if ($item->wasRecentlyCreated) {
                $c->notes()->create(['author' => 'System', 'category' => 'Enrollment', 'priority' => 'High', 'body' => 'ESIID conflict: '.$list->pluck('detail')->implode(' · ').'. Added to ESIID Conflicts.']);
                $new++;
            }
        }

        return ['OK', $rows->count() ? $rows->count().' '.str('conflict')->plural($rows->count()).' ('.$new.' new).' : 'No ESIID conflicts.'];
    }
}
