<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Accounts that look like the same customer: same email, phone, ESIID, or name and ZIP (merged accounts left out). */
class Duplicates
{
    public const MATCHES = ['email' => 'Same email', 'phone' => 'Same phone', 'esiid' => 'Same ESIID', 'name_zip' => 'Same name and ZIP'];

    /** Groups: [match, value, customers], biggest groups first. */
    public static function groups(?string $match = null): Collection
    {
        $phone = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, '(', ''), ')', ''), ' ', ''), '-', ''), '.', '')";
        $keys = [
            'email' => 'LOWER(TRIM(email))',
            'phone' => $phone,
            'esiid' => 'TRIM(esiid)',
            'name_zip' => "LOWER(TRIM(name)) || '|' || zip",
        ];
        $groups = collect();
        foreach ($keys as $m => $expr) {
            if ($match && $match !== $m) {
                continue;
            }
            $values = Customer::whereNull('merged_into_id')->selectRaw($expr.' as k, count(*) as n')
                ->whereRaw($expr.' is not null')->whereRaw($expr." <> ''")->when($m === 'phone', fn ($q) => $q->whereRaw('length('.$phone.') >= 10'))
                ->groupBy(DB::raw($expr))->havingRaw('count(*) > 1')->orderByDesc('n')->limit(500)->pluck('n', 'k');
            if ($values->isEmpty()) {
                continue;
            }
            $customers = Customer::whereNull('merged_into_id')->selectRaw('customers.*, '.$expr.' as dup_key')->whereIn(DB::raw($expr), $values->keys()->map(fn ($k) => (string) $k)->all())
                ->orderBy('created_at')->get()->groupBy('dup_key');
            foreach ($values as $k => $n) {
                $group = $customers->get((string) $k) ?? $customers->get($k);
                if ($group && $group->count() > 1) {
                    $groups->push(['match' => $m, 'value' => self::show($m, (string) $k, $group->first()), 'customers' => $group]);
                }
            }
        }

        return $groups->sortByDesc(fn ($g) => $g['customers']->count())->values();
    }

    private static function show(string $m, string $k, ?Customer $c): string
    {
        return match ($m) {
            'email' => $k,
            'phone' => $c?->phone ?? $k,
            'name_zip' => ($c?->name ?? '').' · '.($c?->zip ?? ''),
            default => $k,
        };
    }
}
