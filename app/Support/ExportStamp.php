<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/** The line added to the end of every spreadsheet or CSV export: who exported it and when, so a copy can be traced. */
class ExportStamp
{
    public const MARK = 'Exported by ';

    public static function text(?User $u = null): ?string
    {
        $u ??= Auth::guard('web')->user();

        return $u ? self::MARK.$u->name.' ('.$u->email.') on '.now()->setTimezone(config('corral.text_hours.timezone', 'America/Chicago'))->format('n/j/Y g:i A T') : null;
    }
}
