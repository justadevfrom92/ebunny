<?php

namespace Database\Seeders;

use App\Models\Bill;
use App\Models\Customer;
use App\Models\DoNotCall;
use App\Models\HistoryItem;
use App\Models\PastDueNotice;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Sample data (all fictional): a past-due account, a duplicate account, a Do Not Call number, assigned queue items, contact changes. */
class CorralToolsSeeder extends Seeder
{
    public function run(): void
    {
        $csr = User::where('email', 'csr@example.com')->first();
        $lead = User::where('email', 'lead@example.com')->first();
        $pool = Customer::where('account', '!=', '1219000000')->where('status', 'Good - On Flow')->has('bills')->orderBy('id')->get();

        // Past due: 12 days after the due date, reminder and disconnect notice done
        if ($c = $pool->get(4)) {
            $bill = Bill::where('customer_id', $c->id)->latest('billed_on')->first();
            $bill->update(['due_on' => today()->subDays(12), 'paid_on' => null, 'amount_paid' => 0]);
            $c->update(['balance' => $bill->amount, 'due_date' => $bill->due_on]);
            PastDueNotice::create(['customer_id' => $c->id, 'bill_id' => $bill->id, 'step' => 'reminder', 'created_at' => today()->subDays(11)->setTime(15, 5)]);
            PastDueNotice::create(['customer_id' => $c->id, 'bill_id' => $bill->id, 'step' => 'notice', 'created_at' => today()->subDays(2)->setTime(15, 5)]);
            $c->notes()->create(['author' => 'System', 'category' => 'Billing', 'action' => 'Disconnect notice', 'priority' => 'High', 'created_at' => today()->subDays(2)->setTime(15, 5),
                'body' => 'Disconnect notice for bill '.$bill->reference.' (due '.$bill->due_on->format('n/j/Y').'). Disconnection possible on or after '.today()->addDays(8)->format('n/j/Y').'.']);
        }

        // A duplicate: the same person signed up twice with the same email and phone
        if ($orig = $pool->get(6)) {
            $dup = $orig->replicate(['account', 'ticket', 'merged_into_id', 'referral_code', 'username']);
            $dup->account = (string) (1219900000 + $orig->id);
            $dup->ticket = 'T'.Str::upper(Str::random(8));
            $dup->status = 'Pending - No Deposit Due';
            $dup->balance = 0;
            $dup->created_at = now()->subDays(3);
            $dup->saveQuietly();
        }

        // Do Not Call: one customer's number and one number with no account
        if ($c = $pool->get(8)) {
            DoNotCall::create(['phone' => DoNotCall::digits($c->phone), 'reason' => 'Asked on a call not to be called again', 'customer_id' => $c->id, 'user_id' => $csr?->id]);
        }
        DoNotCall::create(['phone' => '5125550199', 'reason' => 'Not a customer; asked to be removed', 'user_id' => $lead?->id]);

        // Queue items: some assigned
        foreach (WorkItem::whereNull('resolved_at')->orderBy('id')->take(6)->get() as $i => $w) {
            if ($i % 2 === 0) {
                $w->update(['assigned_to' => ($i % 4 === 0 ? $csr : $lead)?->id, 'assigned_at' => now()->subHours(3 + $i)]);
            }
        }

        // Contact changes on the main account: staff fixed the email, the customer changed their phone in My Account
        $main = Customer::where('account', '1219000000')->first();
        if ($main) {
            HistoryItem::create(['customer_id' => $main->id, 'user_id' => $csr?->id, 'model' => 'TicketCustomer_model', 'group' => 'Account Attributes', 'record_id' => $main->id,
                'action' => 'updated', 'summary' => $main->name.' — email changed', 'changes' => ['email' => ['avery.sample@exmaple.com', $main->email]], 'ip' => '10.0.0.12', 'created_at' => now()->subDays(40)]);
            HistoryItem::create(['customer_id' => $main->id, 'model' => 'TicketCustomer_model', 'group' => 'Account Attributes', 'record_id' => $main->id,
                'action' => 'updated', 'summary' => $main->name.' — phone changed', 'changes' => ['phone' => ['(512) 555-0110', $main->phone]], 'ip' => '203.0.113.24', 'created_at' => now()->subDays(9)]);
        }
    }
}
