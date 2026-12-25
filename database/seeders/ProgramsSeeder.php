<?php

namespace Database\Seeders;

use App\Models\CommissionPayment;
use App\Models\ContractLetter;
use App\Models\CrmLead;
use App\Models\Customer;
use App\Models\CustomerFlag;
use App\Models\PlanTerm;
use App\Models\SiteNotice;
use App\Models\User;
use App\Support\Commissions;
use App\Support\SurveyEmails;
use Illuminate\Database\Seeder;

/**
 * Sample data (all fictional): closed accounts with checklists part done, customers on the low-income discount,
 * critical care end dates, contract letters to print, partner accounts with bills for commissions, and past outages.
 */
class ProgramsSeeder extends Seeder
{
    public function run(): void
    {
        $finance = User::where('email', 'finance@example.com')->first();
        $csr = User::where('email', 'csr@example.com')->first();

        // Closed accounts: realistic close dates; one hand-checked item done
        Customer::whereIn('status', SurveyEmails::LEAVING)->orderBy('id')->get()->each(function (Customer $c, int $i) use ($csr) {
            $c->forceFill(['closed_on' => today()->subDays(12 + 9 * $i), 'closing_checks' => $i === 0 ? ['utility' => ['by' => $csr?->name ?? 'Staff', 'at' => now()->subDays(5)->toIso8601String()]] : null])->saveQuietly();
        });

        // Low-income discount: one recently certified, one due to re-certify, one that ended
        $pool = Customer::where('status', 'Good - On Flow')->where('account', '!=', '1219000000')->orderBy('id')->limit(3)->get();
        foreach ([[-60, 305], [-340, 20], [-400, -35]] as $i => [$from, $until]) {
            if ($c = $pool[$i] ?? null) {
                $c->forceFill(['low_income_certified_on' => today()->addDays($from), 'low_income_expires_on' => today()->addDays($until)])->saveQuietly();
            }
        }

        // Critical care: end dates on the flags there are, plus one already ended
        $flag = config('corral.critical_care.flag');
        $cc = CustomerFlag::where('flag', $flag)->whereNull('removed_at')->get();
        if ($cc->count() < 3 && ($extra = Customer::where('status', 'Good - On Flow')->whereNotIn('id', $cc->pluck('customer_id'))->where('account', '!=', '1219000000')->skip(5)->first())) {
            $cc->push(CustomerFlag::create(['customer_id' => $extra->id, 'flag' => $flag, 'author' => 'CS Lead Demo', 'created_at' => now()->subMonths(13)]));
        }
        foreach ($cc->values() as $i => $f) {
            $f->update(['expires_on' => today()->addDays([18, 160, -6][$i % 3])]);
        }

        // Contract letters: a few paper-billing customers whose contracts end soon, one letter printed and one mailed
        $terms = PlanTerm::where('status', 'current')->whereHas('customer', fn ($q) => $q->where('status', 'Good - On Flow')->where('account', '!=', '1219000000'))
            ->whereDoesntHave('customer.planTerms', fn ($p) => $p->where('status', 'pending'))->orderBy('id')->limit(5)->get();
        foreach ($terms as $i => $t) {
            $t->update(['contract_end' => today()->addDays(16 + 6 * $i)]);
            $t->customer->forceFill(['paperless' => false])->saveQuietly();
        }
        if ($t = $terms->get(3)) {
            ContractLetter::create(['plan_term_id' => $t->id, 'customer_id' => $t->customer_id, 'printed_at' => now()->subDays(2), 'printed_by' => $csr?->id]);
        }
        if ($t = $terms->get(4)) {
            ContractLetter::create(['plan_term_id' => $t->id, 'customer_id' => $t->customer_id, 'printed_at' => now()->subDays(9), 'printed_by' => $csr?->id, 'mailed_at' => now()->subDays(8), 'mailed_by' => $csr?->id]);
        }

        // Commissions: partner leads that became billed accounts; last month's first partner is paid
        $billed = Customer::whereHas('bills')->whereNotIn('id', CrmLead::whereNotNull('customer_id')->pluck('customer_id'))->where('account', '!=', '1219000000')->orderByDesc('id')->limit(4)->pluck('id');
        CrmLead::whereNotNull('partner_id')->whereNull('customer_id')->orderBy('id')->limit($billed->count())->get()
            ->each(fn ($l, $i) => $l->update(['customer_id' => $billed[$i], 'stage' => 'won', 'closed_at' => now()->subMonths(8)]));
        $last = today()->startOfMonth()->subMonths(2);
        if ($row = Commissions::month($last)->first(fn ($r) => $r['amount'] > 0)) {
            CommissionPayment::create(['crm_partner_id' => $row['partner']->id, 'month' => $last->format('Y-m'), 'accounts' => $row['accounts']->count(), 'kwh' => $row['kwh'],
                'revenue' => $row['revenue'], 'amount' => $row['amount'], 'reference' => 'CHK 10482', 'paid_by' => $finance?->id, 'created_at' => $last->copy()->addMonth()->addDays(9)]);
        }

        // Past outages (all ended)
        foreach ([
            [3, 4 * 60 + 10, 'Storm outages in west Houston', 'Thunderstorms knocked out power to parts of west Houston. The utility is working on repairs.', '77082 77083 77084'],
            [21, 95, 'Equipment failure downtown Dallas', 'A substation problem has cut power to parts of downtown Dallas.', '75201 75202'],
            [47, 7 * 60 + 40, 'Winter storm outages', 'Ice and high winds caused outages across the Houston area.', '770 774 775'],
            [88, 52, 'Planned maintenance, Fort Worth', 'The utility is doing planned work on lines serving these ZIP codes.', '76102'],
            [140, 3 * 60 + 5, 'Hurricane outages on the coast', 'High winds caused widespread outages. Restoration may take several days.', '784 77573'],
            [205, 2 * 60 + 30, 'Heat wave outages', 'High demand during the heat wave caused local outages in Abilene.', '79601'],
            [290, 6 * 60, 'Flooding outages in west Houston', 'Flooding damaged equipment serving these areas.', '77082 77094'],
        ] as [$daysAgo, $minutes, $title, $message, $zips]) {
            $start = now()->subDays($daysAgo)->setTime(14, 20);
            SiteNotice::create(['tone' => 'outage', 'title' => $title, 'message' => $message, 'zips' => $zips, 'created_by' => $csr?->id,
                'created_at' => $start, 'updated_at' => $start->copy()->addMinutes($minutes), 'ended_at' => $start->copy()->addMinutes($minutes), 'ended_by' => $csr?->id]);
        }
    }
}
