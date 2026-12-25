<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Refund;
use Illuminate\Database\Seeder;

/** Sample data (all fictional): a deposit that's earned its refund, and closed accounts still owing for Bad Debt. */
class MoneyToolsSeeder extends Seeder
{
    public function run(): void
    {
        // A year of on-time bills for one deposit customer: copies of their oldest bill, a month apart, each paid 3 days early
        if ($c = Customer::where('deposit_held', '>', 0)->whereHas('bills')->orderByDesc('id')->first()) {
            $oldest = $c->bills()->orderBy('billed_on')->first();
            $need = 12 - $c->bills()->count();
            for ($i = 1; $i <= $need; $i++) {
                $b = $oldest->replicate(['invoice', 'reference']);
                $b->billed_on = $oldest->billed_on->copy()->subMonthsNoOverflow($i);
                $b->due_on = $b->billed_on->copy()->addDays(21);
                $b->paid_on = $b->due_on->copy()->subDays(3);
                $b->reference = 'BILL-OLD-'.$c->account.'-'.$i;
                $b->invoice = $oldest->invoice ? $oldest->invoice.'-'.$i : null;
                $b->saveQuietly();
            }
            $c->bills()->where('due_on', '<=', today())->update(['paid_on' => \DB::raw('date(due_on, \'-2 days\')')]);
        }

        // Closed accounts last billed long ago, still owing
        $old = today()->subDays((int) config('billing.bad_debt.days'));
        foreach (Customer::whereIn('status', config('billing.bad_debt.statuses'))->whereNull('merged_into_id')->whereDoesntHave('bills', fn ($q) => $q->where('billed_on', '>', $old))->orderBy('id')->take(2)->get() as $i => $c) {
            $c->update(['balance' => [212.5, 84.12][$i]]);
        }

        // One deposit refund waiting for approval, so the request shows in Refunds
        if (($d = Customer::where('deposit_held', '>', 0)->orderBy('id')->first()) && ! Refund::where('customer_id', $d->id)->exists()) {
            Refund::create(['customer_id' => $d->id, 'kind' => 'deposit', 'amount' => min(50, (float) $d->deposit_held), 'method' => 'Check', 'reason' => 'Partial deposit refund after a billing review', 'status' => 'requested']);
        }
    }
}
