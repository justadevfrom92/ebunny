<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Support\EflCheck;

/** Every morning: compare each plan's printed EFL prices with the live rates and tell Astro about mismatches. */
class EflCheckCommand extends TrackedCommand
{
    protected $signature = 'et:efl-check {--user= : ID of the admin who ran it}';

    protected $description = 'Check the prices printed on EFLs against the live rates';

    protected function work(): array
    {
        $rows = EflCheck::rows();
        $bad = $rows->where('status', 'mismatch');
        $missing = $rows->where('status', 'missing')->count();
        if ($bad->isNotEmpty()) {
            AdminNotification::notify(AdminNotification::appUsers('astro'), 'efl', $bad->count().' EFL '.str('price')->plural($bad->count()).' don\'t match the rates',
                $bad->take(5)->map(fn ($r) => $r['plan']->name.' ('.$r['market']->short.')')->implode(', ').($bad->count() > 5 ? ' and '.($bad->count() - 5).' more' : '').'.',
                route('astro.efl.index', ['show' => 'mismatch']));
        }

        return [$bad->isNotEmpty() ? 'Warning' : 'OK', $rows->count().' plan and area '.str('price')->plural($rows->count()).' checked: '.$bad->count().' '.str('mismatch')->plural($bad->count()).', '.$missing.' with no EFL prices entered.'];
    }
}
