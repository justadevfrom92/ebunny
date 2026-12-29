<?php

namespace Database\Seeders;

use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\OnCallShift;
use App\Models\Page;
use App\Models\PolicyRead;
use App\Models\PolicyUpdate;
use App\Models\PromoCode;
use App\Models\RatingFollowup;
use App\Models\Role;
use App\Models\SupportTicket;
use App\Models\TicketTagRule;
use App\Models\User;
use App\Support\HelpArticles;
use App\Support\HelpGaps;
use App\Support\MissedCalls;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sample data (all made up) for: due date change limits, credit check outcomes, a locked My Account login,
 * preferred names, ticket auto-tags, bad rating follow-ups, missed calls, on-call dates, website checks,
 * help article gaps and reviews, a scheduled page, a promo code ending soon, policy updates, weekly usage opt-ins.
 */
class RoundThreeSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('email', 'admin@example.com')->first() ?? User::first();
        $customers = Customer::where('status', 'like', 'Good%')->orderBy('id')->limit(12)->get();

        // Due date changes: one customer used 2 of 3 this year; one used all 3
        foreach ([[0, 2], [1, 3]] as [$i, $n]) {
            if ($c = $customers[$i] ?? null) {
                foreach (range(1, $n) as $k) {
                    DB::table('due_day_changes')->insert(['customer_id' => $c->id, 'from_day' => 5 + $k, 'to_day' => 6 + $k, 'changed_by' => 'Customer (My Account)', 'created_at' => now()->startOfYear()->addDays(20 * $k)]);
                }
            }
        }

        // Credit check outcomes from website sign-ups (the SSN itself is never kept)
        foreach (['passed', 'deposit', 'passed', 'not_checked'] as $k => $outcome) {
            $customers->get($k + 2)?->forceFill(['credit_check' => $outcome, 'credit_checked_at' => now()->subDays(10 + $k * 7)])->saveQuietly();
        }

        // A My Account login locked after 5 wrong passwords; preferred names; weekly usage opt-ins
        $customers->get(6)?->forceFill(['failed_logins' => 5, 'login_locked_at' => now()->subHours(3)])->saveQuietly();
        $customers->get(7)?->forceFill(['preferred_name' => 'Sunny'])->saveQuietly();
        $customers->get(8)?->forceFill(['preferred_name' => 'J.R.'])->saveQuietly();
        foreach ([3, 7, 9] as $i) {
            $customers->get($i)?->forceFill(['weekly_usage_email' => true])->saveQuietly();
        }

        // Ticket auto-tag rules, applied to existing customer tickets
        foreach ([['autopay', 'AutoPay'], ['refund', 'Refund'], ['outage', 'Outage'], ['higher', 'High Bill'], ['sign in', 'Login'], ['paperless', 'Paperless'], ['deposit', 'Deposit']] as [$kw, $tag]) {
            TicketTagRule::create(['keyword' => $kw, 'tag' => $tag, 'active' => true, 'created_by' => $admin?->id]);
        }
        SupportTicket::with('messages')->latest('id')->limit(80)->get()->each(function ($t) {
            $text = $t->subject.' '.$t->messages->where('author', 'customer')->pluck('body')->implode(' ');
            TicketTagRule::apply($t, $text);
        });

        // Bad ratings → Lead follow-ups (one done)
        $bad = SupportTicket::where('rating', 'bad')->limit(4)->get();
        if ($bad->isEmpty()) {
            $bad = SupportTicket::whereIn('status', ['solved', 'closed'])->limit(3)->get()->each(fn ($t) => $t->forceFill(['rating' => 'bad', 'rated_at' => now()->subDays(2), 'rating_comment' => 'Took too long to hear back.'])->saveQuietly());
        }
        $lead = User::where('email', 'lead@example.com')->first();
        foreach ($bad as $k => $t) {
            $f = RatingFollowup::firstOrCreate(['support_ticket_id' => $t->id], ['status' => 'open']);
            if ($k === 0 && $lead) {
                $f->update(['status' => 'done', 'user_id' => $lead->id, 'outcome' => array_key_first(RatingFollowup::OUTCOMES), 'note' => 'Called; explained the delay and set up AutoPay.', 'done_at' => now()->subDay()]);
            }
        }

        // Missed calls (callers who hung up waiting) → call backs
        foreach (['7135550142', '2815550177', '8325550109'] as $k => $phone) {
            MissedCalls::record($phone, now()->subMinutes(40 + $k * 25)->toDateTimeString(), 180 + $k * 60);
        }
        MissedCalls::queue();
        MissedCalls::record('9365550133', now()->subMinutes(5)->toDateTimeString(), 95);

        // On-call dates: this week and next
        $sheriff = AdminNotification::appUsers('sheriff')->values();
        foreach ([0, 1] as $w) {
            if ($u = $sheriff[$w % max(1, $sheriff->count())] ?? null) {
                OnCallShift::create(['user_id' => $u->id, 'starts_on' => today()->startOfWeek()->addWeeks($w), 'ends_on' => today()->startOfWeek()->addWeeks($w)->endOfWeek(), 'note' => $w ? null : 'Cell is in the staff directory', 'created_by' => $admin?->id]);
            }
        }

        // Website checks: a broken link on a published page
        $page = Page::where('status', 'Published')->whereNull('file')->first();
        DB::table('link_checks')->insert([
            ['url' => '/plans/old-summer-special', 'found_on' => '/'.ltrim($page?->path ?? 'get-to-learnin', '/'), 'status' => 404, 'error' => null, 'checked_at' => now()->subDays(2)],
            ['url' => 'https://www.example.org/energy-tips', 'found_on' => '/get-to-learnin', 'status' => 200, 'error' => null, 'checked_at' => now()->subDays(2)],
        ]);

        // Help articles: last month's gaps report, one draft started, one dismissed; older review dates
        $run = HelpGaps::run();
        $open = $run->items()->where('status', 'open')->get();
        if ($first = $open->first()) {
            $first->update(['status' => 'dismissed', 'handled_by' => $admin?->id]);
        }
        $articles = HelpArticles::query()->get();
        foreach ($articles as $k => $a) {
            $a->forceFill(['reviewed_at' => $k < 2 ? now()->subMonths(7 + $k) : now()->subMonth(), 'reviewed_by' => $admin?->id])->saveQuietly();
        }

        // A draft page scheduled to go live
        if ($hub = Page::where('path', 'get-to-learnin')->first()) {
            Page::create(['path' => 'get-to-learnin/winter-bill-tips', 'title' => 'Winter Bill Tips', 'status' => 'Draft', 'site_id' => $hub->site_id, 'template_id' => $hub->template_id,
                'content_primary_id' => $hub->content_primary_id, 'publish_at' => now()->addDays(3)->setTime(14, 0), 'publish_by' => $admin?->id]);
        }

        // A promo code ending in 5 days
        PromoCode::updateOrCreate(['code' => 'HOLIDAY25'], ['description' => '$25 bill credit for holiday sign-ups', 'credit' => 25, 'starts_on' => today()->subMonth(), 'ends_on' => today()->addDays(5), 'active' => true]);

        // Policy updates: one for everyone (some have read it), one for Customer Service
        $p1 = PolicyUpdate::create(['title' => 'New refund approval limits', 'body' => "Refunds over \$250 now need a Lead's approval.\nRefunds under \$250 can be sent by any staff member with the Refunds right.", 'created_by' => $admin?->id]);
        $p1->forceFill(['created_at' => now()->subDays(3)])->saveQuietly();
        foreach (User::where('active', true)->orderBy('id')->limit(6)->get() as $u) {
            PolicyRead::create(['policy_update_id' => $p1->id, 'user_id' => $u->id, 'read_at' => now()->subDays(2)]);
        }
        $cs = Role::whereIn('name', ['Customer Service', 'Customer Service Lead'])->pluck('id')->all();
        PolicyUpdate::create(['title' => 'Caller check before account changes', 'body' => 'Ask the caller check questions before any change to an account, every time, even for callers you know.', 'roles' => $cs ?: null, 'created_by' => $admin?->id]);
    }
}
