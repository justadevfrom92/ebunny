<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Rate;
use App\Models\Role;
use App\Models\SiteNotice;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\RateChangeNotices;
use App\Support\SurveyEmails;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sample data (all fictional) for: a coming rate change on a month-to-month plan, unmatched payments,
 * credit balance ages, deposit interest credited, a bouncing email and a bad phone, an outage-tagged ticket,
 * slow pages, a records hold, the read-only Auditor role, a caller check, shown hidden details and a reason to open.
 */
class MoneyPrivacySeeder extends Seeder
{
    public function run(): void
    {
        $morgan = User::where('email', 'like', 'morgan.placeholder@%')->first() ?? User::first();
        $finance = User::where('email', 'finance@example.com')->first() ?? $morgan;
        $csr = User::where('email', 'csr@example.com')->first() ?? $morgan;
        $lead = User::where('email', 'lead@example.com')->first() ?? $morgan;
        $demo = Customer::where('account', '1219000000')->first();
        $others = Customer::where('account', '!=', '1219000000')->whereNotIn('status', SurveyEmails::LEAVING)->whereNull('merged_into_id')->orderBy('id')->get();

        // A month-to-month rate going up in 9 days on a plan and area that has customers; notices sent to most of them
        $pair = Customer::whereIn('plan_id', Plan::where('term', 1)->pluck('id'))->whereIn('status', config('corral.weather_statuses'))
            ->selectRaw('plan_id, market_id, count(*) n')->groupBy('plan_id', 'market_id')->orderByDesc('n')->first();
        if ($pair) {
            $now = Rate::where('plan_id', $pair->plan_id)->where('market_id', $pair->market_id)->whereDate('effective_on', '<=', today())->orderByDesc('effective_on')->first();
            Rate::create(['plan_id' => $pair->plan_id, 'market_id' => $pair->market_id, 'energy' => round((float) ($now->energy ?? 12.9) + 0.8, 2), 'effective_on' => today()->addDays(9), 'created_by' => $morgan->id]);
            RateChangeNotices::send();
        }

        // Unmatched payments: money in that couldn't be tied to an account
        $u = fn (int $days, float $amt, string $method, string $ref, string $payer, string $note, string $status = 'open', ?int $cust = null) => DB::table('unmatched_payments')->insert([
            'received_on' => today()->subDays($days), 'amount' => $amt, 'method' => $method, 'reference' => $ref, 'payer' => $payer, 'note' => $note, 'status' => $status,
            'customer_id' => $cust, 'created_by' => $finance->id, 'resolved_by' => $status === 'open' ? null : $finance->id, 'resolved_at' => $status === 'open' ? null : now()->subDays(max(0, $days - 2)),
            'created_at' => now()->subDays($days), 'updated_at' => now()->subDays(max(0, $days - 2))]);
        $u(2, 142.18, 'Check', 'CHK 10442', 'R. Sampleton', 'No account number on the check stub');
        $u(4, 89.00, 'Money Order', 'MO 55-2091', 'Pat Placeholder', 'Name doesn\'t match any account');
        $u(6, 230.75, 'ACH', 'ACH 7730019', 'FICTIVE HOLDINGS LLC', 'Business payer, no memo');
        $u(9, 61.40, 'Check', 'CHK 2210', 'Jamie Exampleton', 'Returned to sender: no account found', 'returned');

        // Credit balances: how long each has had its credit, one already offered back
        foreach (Customer::where('balance', '<', 0)->orderBy('id')->get() as $i => $c) {
            $c->forceFill(['credit_since' => today()->subDays([75, 40, 12, 95, 5][$i % 5]), 'credit_offer_sent_at' => $i === 3 ? now()->subDays(20) : null])->saveQuietly();
        }

        // A promo code used again on a second account with the same card (fictional card)
        $promo = Customer::whereNotNull('promo_code')->where('promo_code', '!=', '')->where('account', '!=', '1219000000')->orderBy('id')->get();
        if ($promo->count() >= 2 && ($card = DB::table('payment_methods')->where('customer_id', $promo[0]->id)->whereNotNull('last4')->first())) {
            $promo[1]->forceFill(['promo_code' => $promo[0]->promo_code])->saveQuietly();
            DB::table('payment_methods')->insert(['customer_id' => $promo[1]->id, 'type' => $card->type, 'last4' => $card->last4, 'expires' => $card->expires, 'vendor' => $card->vendor,
                'autopay' => false, 'created_at' => now()->subDays(10), 'updated_at' => now()->subDays(10)]);
        }

        // A bouncing email and a phone that doesn't work
        if ($c = $others->get(3)) {
            $c->forceFill(['email_bounced_at' => now()->subDays(3)])->saveQuietly();
        }
        if ($c = $others->get(4)) {
            $c->forceFill(['phone_bad_at' => now()->subDays(1), 'phone_bad_reason' => 'Disconnected number'])->saveQuietly();
        }

        // A ticket opened during an outage in the customer's ZIP
        if (($n = SiteNotice::where('tone', 'outage')->latest('id')->first()) && ($t = SupportTicket::whereNotNull('customer_id')->where('topic', 'outage')->first() ?? SupportTicket::whereNotNull('customer_id')->first())) {
            $t->forceFill(['site_notice_id' => $n->id])->saveQuietly();
        }

        // Slow pages (made up)
        foreach ([['corral.customers.show', '/admin/corral/customers/12', 2840], ['corral.customers.index', '/admin/corral/customers', 2310], ['caboose.cash', '/admin/caboose/cash', 4120],
            ['corral.customers.show', '/admin/corral/customers/40', 3105], ['ranger.tickets.index', '/admin/ranger/tickets', 2050], ['caboose.cash', '/admin/caboose/cash', 3890]] as $i => [$route, $path, $ms]) {
            DB::table('slow_requests')->insert(['route' => $route, 'method' => 'GET', 'path' => $path, 'ms' => $ms, 'user_id' => [$morgan, $finance, $csr][$i % 3]->id, 'created_at' => now()->subHours(3 + $i * 7)]);
        }

        // Inbound calls over the last 8 weeks (fictional, short, no transcript) so Queue Forecast has a pattern: busy mornings, Mondays busiest
        $dispositions = ['Balance Inquiry', 'Payment', 'Move In', 'Plan Question', 'Outage'];
        $ids = Customer::orderBy('id')->limit(40)->pluck('id')->all();
        $agents = [$csr->id, $lead->id, $morgan->id];
        $rows = [];
        for ($d = 1; $d <= 56; $d++) {
            $day = today('America/Chicago')->subDays($d);
            if ($day->isWeekend()) {
                continue;
            }
            foreach ([8 => 3, 9 => 5, 10 => 4, 11 => 3, 12 => 2, 13 => 3, 14 => 2, 15 => 2, 16 => 2, 17 => 1] as $hour => $n) {
                $n += $day->isMonday() ? 2 : 0;
                for ($k = 0; $k < $n; $k++) {
                    $i = $d * 31 + $hour * 7 + $k;
                    $rows[] = ['customer_id' => $ids[$i % count($ids)], 'user_id' => $agents[$i % 3], 'phone' => '(555) 010-'.str_pad((string) (1000 + $i % 9000), 4, '0', STR_PAD_LEFT), 'direction' => 'inbound',
                        'started_at' => $day->copy()->setTime($hour, ($i * 13) % 60)->setTimezone('UTC'), 'duration_sec' => 120 + ($i * 37) % 600, 'disposition' => $dispositions[$i % 5],
                        'transcript' => "Agent: Thanks for calling, how can I help?\nCustomer: I have a question about ".strtolower($dispositions[$i % 5]).".\nAgent: I can help with that. Let me pull up your account.\nCustomer: Thanks.\nAgent: You're all set. Anything else?\nCustomer: No, that's it."];
                }
            }
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('phonecalls')->insert($chunk);
        }

        // A records hold on a closed account
        if ($closed = Customer::whereIn('status', SurveyEmails::LEAVING)->orderBy('id')->first()) {
            $closed->forceFill(['records_hold_at' => now()->subDays(30), 'records_hold_by' => $lead->id, 'records_hold_reason' => 'PUC complaint still open'])->saveQuietly();
        }

        // Read-only Auditor role and a fictional auditor
        $auditor = Role::updateOrCreate(['name' => 'Auditor'], ['perms' => ['corral', 'caboose', 'walker'], 'read_only' => true]);
        User::updateOrCreate(['email' => 'auditor@example.com'], ['name' => 'Quinn Auditwell', 'password' => env('ADMIN_DEMO_PASSWORD', 'password'), 'password_changed_at' => now(),
            'role_id' => $auditor->id, 'active' => true, 'title' => 'Outside Auditor', 'department' => 'Finance', 'location' => 'Remote', 'extra_perms' => [], 'denied_perms' => []]);

        if ($demo) {
            // An earlier caller check and two looks at the hidden SSN
            DB::table('caller_checks')->insert(['customer_id' => $demo->id, 'user_id' => $csr->id, 'caller' => $demo->name, 'checks' => json_encode(['name', 'address', 'ssn']), 'created_at' => now()->subDays(2)]);
            foreach ([[$csr, 2], [$lead, 26]] as [$who, $h]) {
                DB::table('sensitive_reveals')->insert(['customer_id' => $demo->id, 'user_id' => $who->id, 'field' => 'ssn', 'ip' => '10.0.0.'.(20 + $h), 'created_at' => now()->subHours($h)]);
            }
        }
        // A reason given to open a flagged account
        if ($flagged = Customer::whereHas('flags', fn ($q) => $q->whereIn('flag', config('corral.open_reason_flags')))->first()) {
            DB::table('account_views')->insert(['customer_id' => $flagged->id, 'user_id' => $lead->id, 'ip' => '10.0.0.31', 'reason' => 'Fraud review', 'created_at' => now()->subDays(1)]);
        }
    }
}
