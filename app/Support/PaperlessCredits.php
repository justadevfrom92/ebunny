<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\LedgerEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Paperless Billing sign-ups: each change is tracked, and the first sign-up earns config billing.paperless_credit once. */
class PaperlessCredits
{
    public static function turnedOn(Customer $c): void
    {
        $amount = (float) config('billing.paperless_credit');
        $credit = $amount > 0 && ! $c->paperless_credited_at ? $amount : null;
        DB::table('paperless_changes')->insert(['customer_id' => $c->id, 'on' => true, 'credit' => $credit, 'created_at' => now()]);
        if ($credit) {
            LedgerEntry::create(['customer_id' => $c->id, 'kind' => 'credit', 'amount' => $credit, 'description' => 'Paperless sign-up credit']);
            $c->forceFill(['paperless_credited_at' => now()])->saveQuietly();
            $c->notes()->create(['author' => 'System', 'category' => 'Products', 'body' => 'Paperless sign-up credit of $'.number_format($credit, 2).' added (pending on the next bill).']);
        }
    }

    /** Month by month for the last $months: [month => [on, off, credits, credit_total]] */
    public static function months(int $months = 12): Collection
    {
        $rows = DB::table('paperless_changes')->where('created_at', '>=', today()->startOfMonth()->subMonths($months - 1))->get();

        return collect(range($months - 1, 0))->mapWithKeys(function ($i) use ($rows) {
            $m = today()->startOfMonth()->subMonths($i)->format('Y-m');
            $in = $rows->filter(fn ($r) => str_starts_with($r->created_at, $m));

            return [$m => ['on' => $in->where('on', true)->count(), 'off' => $in->where('on', false)->count(),
                'credits' => $in->whereNotNull('credit')->count(), 'credit_total' => (float) $in->sum('credit')]];
        });
    }
}
