<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Customer;
use App\Models\MarketingChannel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lead source ROI by MSID: accounts signed up in the period, how many are still with us, what they've been
 * billed (revenue), against the marketing spend entered for those months (Caboose → Source ROI).
 */
class SourceRoi
{
    public static function code(?string $msid): string
    {
        return trim(explode(' - ', (string) $msid)[0]) ?: 'None';
    }

    /** @return Collection<int, array{msid: string, name: string, type: ?string, accounts: int, active: int, revenue: float, spend: float, per_account: ?float, roi: ?float}> */
    public static function table(int $months): Collection
    {
        $from = today()->startOfMonth()->subMonths($months - 1);
        $customers = Customer::where('created_at', '>=', $from)->whereNull('merged_into_id')->get(['id', 'msid', 'status']);
        $revenue = Bill::whereIn('customer_id', $customers->pluck('id'))->selectRaw('customer_id, sum(amount) s')->groupBy('customer_id')->pluck('s', 'customer_id');
        $spend = DB::table('channel_spend')->where('month', '>=', $from->format('Y-m'))->selectRaw('msid, sum(amount) s')->groupBy('msid')->pluck('s', 'msid');
        $channels = MarketingChannel::get()->keyBy('msid');
        $codes = $customers->map(fn ($c) => self::code($c->msid))->merge($spend->keys())->merge($channels->keys())->unique();

        return $codes->map(function ($code) use ($customers, $revenue, $spend, $channels) {
            $mine = $customers->filter(fn ($c) => self::code($c->msid) === $code);
            $rev = round((float) $mine->sum(fn ($c) => $revenue[$c->id] ?? 0), 2);
            $sp = round((float) ($spend[$code] ?? 0), 2);
            $fallback = $mine->first()?->msid ? trim(explode(' - ', $mine->first()->msid, 2)[1] ?? '') : '';

            return ['msid' => $code, 'name' => $channels[$code]->name ?? ($fallback ?: 'MSID '.$code), 'type' => $channels[$code]->type ?? null,
                'accounts' => $mine->count(), 'active' => $mine->whereIn('status', EsiidConflicts::LIVE)->count(), 'revenue' => $rev, 'spend' => $sp,
                'per_account' => $sp > 0 && $mine->count() ? round($sp / $mine->count(), 2) : null, 'roi' => $sp > 0 ? round($rev / $sp, 2) : null];
        })->filter(fn ($r) => $r['accounts'] || $r['spend'])->sortByDesc('revenue')->values();
    }
}
