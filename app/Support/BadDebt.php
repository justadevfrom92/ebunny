<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Closed accounts still owing (config billing.bad_debt): a Lead or someone with the Refunds right writes the balance off,
 * or sends the account to collections; Caboose → Bad Debt downloads the collections file.
 */
class BadDebt
{
    /** Closed accounts with a balance, last billed more than N days ago, not yet written off or sent to collections */
    public static function queue(): Builder
    {
        $before = today()->subDays((int) config('billing.bad_debt.days'));

        return Customer::whereIn('status', config('billing.bad_debt.statuses'))->where('balance', '>', 0)
            ->whereNull('written_off_at')->whereNull('collections_at')->whereNull('merged_into_id')
            ->whereDoesntHave('bills', fn ($q) => $q->where('billed_on', '>', $before));
    }

    public static function writeOff(Customer $c, User $by, string $reason): float
    {
        return DB::transaction(function () use ($c, $by, $reason) {
            $amount = round((float) $c->balance, 2);
            LedgerEntry::create(['customer_id' => $c->id, 'kind' => 'credit', 'amount' => $amount, 'description' => 'Bad debt write-off', 'status' => 'applied', 'user_id' => $by->id,
                'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $reason]);
            $c->update(['balance' => 0, 'written_off_at' => now(), 'written_off_amount' => $amount]);
            $c->notes()->create(['user_id' => $by->id, 'author' => $by->name, 'category' => 'Billing', 'body' => 'Balance of $'.number_format($amount, 2).' written off as bad debt. '.$reason]);

            return $amount;
        });
    }

    public static function toCollections(Customer $c, User $by): void
    {
        $c->update(['collections_at' => now(), 'collections_amount' => round((float) $c->balance, 2), 'collections_by' => $by->id]);
        $c->notes()->create(['user_id' => $by->id, 'author' => $by->name, 'category' => 'Billing', 'body' => 'Sent to collections: $'.number_format((float) $c->balance, 2).' owed.']);
    }

    /** The collections file: every account sent and not yet in a file (or all of them again) */
    public static function csv(bool $all = false): array
    {
        $rows = Customer::whereNotNull('collections_at')->when(! $all, fn ($q) => $q->whereNull('collections_exported_at'))->orderBy('collections_at')->get();
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Account', 'Name', 'Address', 'City', 'State', 'Zip', 'Phone', 'Email', 'Amount Owed', 'Last Bill', 'Sent On']);
        foreach ($rows as $c) {
            fputcsv($out, [$c->account, $c->name, trim($c->billing_street ?: $c->address), $c->billing_city ?: $c->city, $c->billing_state ?: 'TX', $c->billing_zip ?: $c->zip,
                $c->phone, $c->email, number_format((float) $c->collections_amount, 2, '.', ''), $c->bills()->max('billed_on'), $c->collections_at->format('Y-m-d')]);
        }
        rewind($out);

        return [stream_get_contents($out), $rows];
    }
}
