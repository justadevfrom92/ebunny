<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\PromoCode;

/** Daily: tell Caboose once when an active promo code ends within config billing.promo_end_warning_days (7) */
class PromoEndWarningsCommand extends TrackedCommand
{
    protected $signature = 'et:promo-end-warnings {--user= : ID of the admin who ran it}';

    protected $description = 'Warn Caboose a week before a promo code ends';

    protected function work(): array
    {
        $days = (int) config('billing.promo_end_warning_days', 7);
        $codes = PromoCode::where('active', true)->whereNull('end_warned_at')->whereNotNull('ends_on')
            ->whereDate('ends_on', '>=', today())->whereDate('ends_on', '<=', today()->addDays($days))->get();
        foreach ($codes as $p) {
            AdminNotification::notify(AdminNotification::appUsers('caboose'), 'promo_ending', 'Promo code '.$p->code.' ends '.$p->ends_on->format('D n/j'),
                ($p->description ? $p->description.'. ' : '').'Extend it or let it end.', route('caboose.promos.edit', $p));
            $p->forceFill(['end_warned_at' => now()])->save();
        }

        return ['OK', $codes->count().' promo '.str('code')->plural($codes->count()).' ending soon.'];
    }
}
