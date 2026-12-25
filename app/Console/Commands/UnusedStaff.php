<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Support\StaffWatch;

/** Weekly: tell Sheriff about staff accounts nobody has signed in to lately. */
class UnusedStaff extends TrackedCommand
{
    protected $signature = 'et:unused-staff {--user= : ID of the admin who ran it}';

    protected $description = 'Tell Sheriff about staff accounts nobody has signed in to lately';

    protected function work(): array
    {
        $u = StaffWatch::unused();
        if ($u->isNotEmpty()) {
            AdminNotification::notify(AdminNotification::appUsers('sheriff'), 'unused-staff', $u->count().' staff '.str('account')->plural($u->count()).' not used in '.config('admin.unused_staff_days').' days',
                $u->take(5)->pluck('name')->implode(', ').($u->count() > 5 ? ' and '.($u->count() - 5).' more' : '').'. See them in Sheriff → Unused Accounts.', route('sheriff.unused-staff'));
        }

        return ['OK', $u->count().' unused staff '.str('account')->plural($u->count()).'.'];
    }
}
