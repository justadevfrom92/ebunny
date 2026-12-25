<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerFile;
use App\Models\PlanTerm;
use App\Models\PromoCode;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Models\WorkItem;
use App\Support\Pdf;
use App\Support\ReferralPayouts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Sample data (all fictional): promo code limits, Refer-a-Friend credits, a customer upload, signed contracts
 * and a year of survey answers for Survey Trends.
 */
class MarketingToolsSeeder extends Seeder
{
    public function run(): void
    {
        PromoCode::where('code', 'FALL25')->update(['max_uses' => 250]);
        PromoCode::where('code', 'WELCOME')->update(['new_customers_only' => true]);

        foreach (ReferralPayouts::due()->get() as $friend) {
            ReferralPayouts::pay($friend);
        }

        // Signed contracts: every current plan signed when it was ordered, except the sample My Account customer's
        $demo = Customer::where('account', '1219000000')->first();
        PlanTerm::with('customer')->where('status', 'current')->when($demo, fn ($q) => $q->where('customer_id', '!=', $demo->id))->get()
            ->each(fn ($t) => $t->updateQuietly(['signed_at' => $t->ordered_at, 'signed_name' => $t->customer?->name, 'signed_ip' => '203.0.113.'.(10 + $t->id % 200)]));

        // One contract ending soon that has already been renewed, for Plan Expiry
        if ($t = PlanTerm::with('plan')->where('status', 'current')->where('contract_end', '>=', today())->orderBy('contract_end')->first()) {
            $start = $t->contract_end->copy()->addDay();
            PlanTerm::create(['customer_id' => $t->customer_id, 'plan_id' => $t->plan_id, 'rate_class' => now()->format('Ymd').'_F_'.$t->plan?->internal, 'status' => 'pending',
                'ordered_at' => now()->subDays(3), 'contract_start' => $start, 'contract_end' => $start->copy()->addMonths(max(1, (int) $t->plan?->term)), 'energy_charge' => $t->energy_charge, 'rate_2000' => $t->rate_2000]);
        }

        // A document the sample customer sent from My Account (a placeholder PDF)
        if ($demo) {
            $pdf = (new Pdf)->text(40, 60, 'Sample lease (fictional)', 18, true)->text(40, 90, 'Placeholder document for the preview. Not a real lease.', 11)->output('Sample lease');
            $path = 'customer-files/'.$demo->account.'/sample-lease.pdf';
            Storage::disk('local')->put($path, $pdf);
            CustomerFile::create(['customer_id' => $demo->id, 'name' => 'lease-2026.pdf', 'kind' => 'upload', 'path' => $path, 'size' => strlen($pdf),
                'uploaded_by' => 'Customer', 'upload_type' => 'Lease or deed', 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);
            $demo->notes()->create(['author' => 'Customer', 'category' => 'Account', 'body' => 'Sent a document from My Account: Lease or deed (lease-2026.pdf).', 'created_at' => now()->subDays(2)]);
            WorkItem::create(['queue' => 'customer-uploads', 'customer_id' => $demo->id, 'summary' => 'Lease or deed: lease-2026.pdf', 'created_at' => now()->subDays(2)]);
        }

        // A year of answers for the busiest survey, so Survey Trends has months to compare: scores dip in the summer, then recover
        $survey = Survey::withCount('responses')->orderByDesc('responses_count')->with('questions')->first();
        $template = $survey?->responses()->first();
        $customers = Customer::inRandomOrder()->limit(80)->pluck('id');
        if ($survey && $template) {
            mt_srand(42);
            foreach (range(11, 3) as $ago) {
                $month = now()->startOfMonth()->subMonths($ago);
                $mood = [11 => .72, 10 => .7, 9 => .66, 8 => .6, 7 => .52, 6 => .5, 5 => .55, 4 => .62, 3 => .68][$ago];
                foreach (range(1, 5 + mt_rand(0, 5)) as $i) {
                    $answers = $template->answers;
                    foreach ($survey->questions as $q) {
                        $roll = min(1, max(0, $mood + (mt_rand(-30, 30) / 100)));
                        if ($q->type === 'rating') {
                            $answers[(string) $q->id] = (string) (int) min(10, round(3.5 + $roll * 7));
                        } elseif ($q->type === 'scale') {
                            $choices = $q->choices();
                            $answers[(string) $q->id] = $choices[(int) round($roll * (count($choices) - 1))];
                        }
                    }
                    SurveyResponse::create(['survey_id' => $survey->id, 'customer_id' => $customers->random(), 'answers' => $answers,
                        'created_at' => $month->copy()->addDays(mt_rand(0, 26))->setTime(mt_rand(8, 20), mt_rand(0, 59))]);
                }
            }
        }
    }
}
