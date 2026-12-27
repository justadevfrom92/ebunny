<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Support\Collection;

/**
 * Promo code used more than once by what looks like the same person: the same card (type, last 4, expiry)
 * or the same service address (street, unit, ZIP) on two or more accounts that used the same code.
 */
class PromoRepeats
{
    /** Each: ['code', 'match' => 'Same card' | 'Same address', 'what' => '•• 4242 (Visa)', 'customers' => Collection] */
    public static function groups(): Collection
    {
        $customers = Customer::whereNotNull('promo_code')->where('promo_code', '!=', '')->with(['paymentMethods' => fn ($q) => $q->select('id', 'customer_id', 'type', 'last4', 'expires')])
            ->get(['id', 'name', 'account', 'promo_code', 'address', 'unit', 'zip', 'status', 'created_at']);
        $out = collect();
        foreach ($customers->groupBy(fn ($c) => strtoupper($c->promo_code)) as $code => $users) {
            if ($users->count() < 2) {
                continue;
            }
            $byCard = [];
            foreach ($users as $c) {
                foreach ($c->paymentMethods as $m) {
                    if ($m->last4) {
                        $byCard[strtolower($m->type.'|'.$m->last4.'|'.$m->expires)][$c->id] = $c;
                    }
                }
            }
            foreach ($byCard as $key => $list) {
                if (count($list) > 1) {
                    [$type, $last4] = explode('|', $key);
                    $out->push(['code' => $code, 'match' => 'Same card', 'what' => '•• '.$last4.' ('.ucfirst($type).')', 'customers' => collect($list)->values()]);
                }
            }
            $byAddress = $users->groupBy(fn ($c) => self::address($c))->filter(fn ($g, $k) => $k !== '' && $g->count() > 1);
            foreach ($byAddress as $list) {
                $f = $list->first();
                $out->push(['code' => $code, 'match' => 'Same address', 'what' => trim($f->address.' '.$f->unit).', '.$f->zip, 'customers' => $list->values()]);
            }
        }

        return $out;
    }

    /** Street + unit + ZIP, lowercased, with common words shortened, so "123 Main Street" matches "123 main st" */
    public static function address(Customer $c): string
    {
        if (! $c->address || $c->address === 'Removed') {
            return '';
        }
        $s = strtolower(trim($c->address.' '.$c->unit).' '.substr((string) $c->zip, 0, 5));
        $s = preg_replace(['/[.,#]/', '/\bstreet\b/', '/\bavenue\b/', '/\broad\b/', '/\bdrive\b/', '/\blane\b/', '/\bboulevard\b/', '/\b(apartment|apt|unit|suite|ste)\b/', '/\s+/'],
            ['', 'st', 'ave', 'rd', 'dr', 'ln', 'blvd', '', ' '], $s);

        return trim($s);
    }
}
