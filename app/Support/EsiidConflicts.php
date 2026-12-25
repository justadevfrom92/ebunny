<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\EsiidHold;
use Illuminate\Support\Collection;

/**
 * ESIID conflicts for pending enrollments (move-ins and switches not on flow yet):
 *  - hold: the ESIID has a switch hold (Corral → ESIID Conflicts)
 *  - shared: another of our accounts is on flow or pending on the same ESIID (and isn't the account it moved from)
 */
class EsiidConflicts
{
    public const PENDING = ['Submitted', 'Pending - Credit', 'Pending - Deposit Due', 'Pending - No Deposit Due', 'Pending - Utility Not Answered'];

    public const LIVE = ['Good - On Flow', 'Submitted', 'Pending - Credit', 'Pending - Deposit Due', 'Pending - No Deposit Due', 'Pending - Utility Not Answered'];

    /** @return Collection<int, array{customer: Customer, kind: string, detail: string, other: ?Customer, hold: ?EsiidHold}> */
    public static function all(): Collection
    {
        $pending = Customer::whereIn('status', self::PENDING)->whereNull('merged_into_id')->whereNotNull('esiid')->where('esiid', '!=', '')->get();
        $holds = EsiidHold::active()->whereIn('esiid', $pending->pluck('esiid'))->get()->keyBy('esiid');
        $others = Customer::whereIn('status', self::LIVE)->whereNull('merged_into_id')->whereIn('esiid', $pending->pluck('esiid'))->get()->groupBy('esiid');
        $rows = collect();
        foreach ($pending as $c) {
            if ($h = $holds[$c->esiid] ?? null) {
                $rows->push(['customer' => $c, 'kind' => 'hold', 'detail' => 'Switch hold since '.$h->placed_on->format('n/j/Y').': '.$h->reason, 'other' => null, 'hold' => $h]);
            }
            foreach (($others[$c->esiid] ?? collect())->where('id', '!=', $c->id) as $o) {
                $rows->push(['customer' => $c, 'kind' => 'shared', 'detail' => 'Also on account '.$o->account.' ('.$o->name.', '.$o->status.')', 'other' => $o, 'hold' => null]);
            }
        }

        return $rows;
    }

    public static function for(Customer $c): Collection
    {
        return self::all()->filter(fn ($r) => $r['customer']->id === $c->id)->values();
    }
}
