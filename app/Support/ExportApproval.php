<?php

namespace App\Support;

use App\Models\AdminNotification;
use App\Models\ReportRun;
use App\Models\User;

/** Exports over config admin.export_approval.rows rows wait for a Lead or admin to approve them before download. */
class ExportApproval
{
    public static function exempt(?User $u): bool
    {
        return $u && ($u->isLead() || $u->can('configure'));
    }

    /** After a run finishes: does it need approval? If so, mark it and tell the Leads. */
    public static function check(ReportRun $run): void
    {
        if ($run->approval || $run->rows <= (int) config('admin.export_approval.rows') || self::exempt($run->user)) {
            return;
        }
        $run->forceFill(['approval' => 'waiting'])->save();
        $leads = User::where('active', true)->get()->filter(fn ($u) => $u->isLead() && $u->id !== $run->user_id);
        AdminNotification::notify($leads, 'export_approval', 'Export waiting for approval: '.$run->label(),
            ($run->user?->name ?? 'Someone').' exported '.number_format($run->rows).' rows.', route('corral.export-approvals'));
    }

    /** Can this file be downloaded now? */
    public static function blocked(ReportRun $run): bool
    {
        return in_array($run->approval, ['waiting', 'denied'], true);
    }
}
