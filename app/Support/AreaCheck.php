<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Market;
use App\Models\ZipRange;
use Illuminate\Support\Collection;

/** Service address ZIP vs the account's utility area (market), using the ZIP ranges set on each market (Sheriff → Markets) */
class AreaCheck
{
    /** The market a ZIP belongs to, or null when no range covers it */
    public static function marketFor(?string $zip): ?Market
    {
        $z = (int) substr(preg_replace('/\D/', '', (string) $zip), 0, 5);

        return $z ? ZipRange::with('market')->where('zip_from', '<=', $z)->where('zip_to', '>=', $z)->first()?->market : null;
    }

    /** The market the ZIP says, when it differs from the account's market; else null */
    public static function mismatch(Customer $c): ?Market
    {
        $m = self::marketFor($c->zip);

        return $m && $m->id !== (int) $c->market_id ? $m : null;
    }

    /** Open accounts (not left) whose ZIP points to a different market: [customer, ZIP's market] */
    public static function all(): Collection
    {
        $ranges = ZipRange::with('market')->get();

        return Customer::with('market')->whereNotIn('status', SurveyEmails::LEAVING)->whereNotNull('zip')->whereNull('merged_into_id')->orderBy('id')->get()
            ->map(function ($c) use ($ranges) {
                $z = (int) substr(preg_replace('/\D/', '', (string) $c->zip), 0, 5);
                $m = $ranges->first(fn ($r) => $z >= $r->zip_from && $z <= $r->zip_to)?->market;

                return $m && $m->id !== (int) $c->market_id ? [$c, $m] : null;
            })->filter()->values();
    }
}
