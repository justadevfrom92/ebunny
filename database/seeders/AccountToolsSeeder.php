<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerTag;
use App\Models\LeadApproval;
use App\Models\PaymentPlan;
use App\Models\SavedSearch;
use App\Models\SmsReply;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Sample data (all fictional) for: pinned notes, customer tags, saved searches, payment plans, a large credit waiting on a Lead and saved SMS replies. */
class AccountToolsSeeder extends Seeder
{
    public function run(): void
    {
        $csr = User::where('email', 'csr@example.com')->first();
        $lead = User::where('email', 'lead@example.com')->first();
        $main = Customer::where('account', '1219000000')->first();
        $others = Customer::where('id', '!=', $main?->id)->where('status', 'Good - On Flow')->orderBy('id')->limit(8)->get();

        // A pinned note at the top of the main account
        if ($main) {
            $n = $main->notes()->create(['user_id' => $csr?->id, 'author' => $csr?->name, 'category' => 'Account', 'priority' => 'Medium',
                'body' => 'Prefers email over phone calls. Works nights, so call backs after 2 PM only.']);
            $n->forceFill(['pinned_at' => now()->subDays(3), 'pinned_by' => $lead?->id])->save();
        }

        // Tags
        $tags = [[$main, 'Medical device'], [$main, 'Spanish speaker'], [$others[0] ?? null, 'Medical device'], [$others[1] ?? null, 'Landlord'], [$others[2] ?? null, 'Landlord'], [$others[3] ?? null, 'Spanish speaker']];
        foreach ($tags as [$c, $tag]) {
            if ($c) {
                CustomerTag::firstOrCreate(['customer_id' => $c->id, 'tag' => $tag], ['user_id' => $csr?->id]);
            }
        }

        // Saved searches for the CSR
        if ($csr) {
            SavedSearch::create(['user_id' => $csr->id, 'name' => 'Medical devices', 'filters' => ['tag' => 'Medical device', 'limit' => 25]]);
            SavedSearch::create(['user_id' => $csr->id, 'name' => 'No ESIID', 'filters' => ['exception' => 'No ESIID', 'limit' => 25]]);
        }

        // Payment plans: one on track, one that missed an installment, one finished
        $plans = [[$others[4] ?? null, 'Payment Arrangement', 360.00, 3, 40, [1], []], [$others[5] ?? null, 'Deferred Payment Plan', 240.00, 4, 50, [1], [2]], [$others[6] ?? null, 'Payment Arrangement', 150.00, 2, 90, [1, 2], []]];
        foreach ($plans as [$c, $kind, $total, $count, $ago, $paid, $missed]) {
            if (! $c) {
                continue;
            }
            $plan = PaymentPlan::start($c, $kind, $total, $count, today()->subDays($ago - 10)->toDateString(), $csr);
            $plan->forceFill(['created_at' => now()->subDays($ago)])->save();
            foreach ($plan->installments as $i) {
                if (in_array($i->number, $paid, true)) {
                    $i->update(['paid_at' => $i->due_on->copy()->subDay()]);
                } elseif (in_array($i->number, $missed, true)) {
                    $i->update(['missed_at' => $i->due_on->copy()->addDay()]);
                }
            }
            $plan->update(['status' => $missed ? 'missed' : (count($paid) === $count ? 'completed' : 'active')]);
        }

        // A credit over the limit, waiting on a Lead
        if ($c = $others[7] ?? null) {
            LeadApproval::create(['customer_id' => $c->id, 'action' => 'add-bill-credit', 'input' => ['amount' => '150.00', 'description' => 'Bill estimated twice in a row'],
                'note' => 'Over $100.00.', 'requested_by' => $csr?->id, 'created_at' => now()->subHours(2), 'updated_at' => now()->subHours(2)]);
        }

        // Saved SMS replies
        foreach ([
            ['Payment received', 'Hi {first_name}, we got your payment. Thank you! Reply here if you have any questions.'],
            ['Bill explained', 'Hi {first_name}, your bill went up because you used more electricity this month. You can see your usage in My Account under Usage.'],
            ['Call back booked', 'Hi {first_name}, we booked a call back for you. We will call the number on account {account}.'],
            ['Outage report', 'Hi {first_name}, outages are handled by your local utility. Please call the outage number on your bill to report it.'],
            ['Wrong number', 'Sorry, it looks like we texted the wrong number. You will not hear from us again at this number.'],
        ] as [$name, $body]) {
            SmsReply::create(['name' => $name, 'body' => $body, 'user_id' => $lead?->id]);
        }
    }
}
