<?php

namespace Tests\Ci;

use App\Models\Callback;
use App\Models\ContentBlock;
use App\Models\Customer;
use App\Models\HelpGapItem;
use App\Models\Page;
use App\Models\PolicyUpdate;
use App\Models\PromoCode;
use App\Models\Rate;
use App\Models\RatingFollowup;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\BillPdf;
use App\Support\DueDayLimit;
use App\Support\HelpArticles;
use App\Support\ImageText;
use App\Support\LeadDigest;
use App\Support\LinkCheck;
use App\Support\OnCall;
use App\Support\WeeklyUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Positive-positive for: SSN used once at sign-up, due date change limits, image descriptions, My Account lockout,
 * old-address email notice, ticket auto-tags, bad rating follow-ups, missed calls, wrap-up time, on-call, policy updates,
 * Lead digest, website link check, help article gaps and reviews, scheduled publishing, promo end warnings,
 * Spanish bill PDF, big rate change warning, preferred name, pay link text, printable summary, weekly usage.
 */
#[Group('positive-positive')]
class RoundThreeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function demo(): Customer
    {
        return Customer::where('account', '1219000000')->firstOrFail();
    }

    public function test_due_date_changes_stop_after_three_a_year(): void
    {
        $c = $this->demo();
        DB::table('due_day_changes')->where('customer_id', $c->id)->delete();
        $c->forceFill(['bill_due_day' => 5])->saveQuietly();
        $this->actingAs($c, 'customer');
        foreach ([6, 7, 8] as $day) {
            $this->put(route('myaccount.due-day'), ['day' => $day])->assertSessionHasNoErrors();
        }
        $this->assertSame(0, DueDayLimit::left($c->fresh()));
        $this->put(route('myaccount.due-day'), ['day' => 9])->assertSessionHasErrors('day');
        $this->assertSame(8, (int) $c->fresh()->bill_due_day);
        $this->get(route('myaccount.bills'))->assertOk()->assertSee('Due date changes left this year: <b>0</b>', false);
    }

    public function test_due_date_changes_stop_after_nine_in_all(): void
    {
        $c = $this->demo();
        DB::table('due_day_changes')->where('customer_id', $c->id)->delete();
        foreach (range(1, 9) as $k) {
            DB::table('due_day_changes')->insert(['customer_id' => $c->id, 'from_day' => 1, 'to_day' => 2, 'changed_by' => 'Test', 'created_at' => now()->subYears(1 + intdiv($k, 3))]);
        }
        $this->assertSame(0, DueDayLimit::left($c));
        $this->assertNotNull(DueDayLimit::refusal($c));
    }

    public function test_content_with_a_described_image_saves_and_shows(): void
    {
        $this->actingAs($this->user('admin@example.com'))->post(route('lando.blocks.store'), ['name' => 'Pic', 'slug' => 'pic-ok', 'html' => '<p>Hi</p><img src="/a.png" alt="A smiling family on a porch">'])->assertSessionHasNoErrors();
        $b = ContentBlock::where('slug', 'pic-ok')->firstOrFail();
        $this->assertSame([], ImageText::missing($b->html));
        $this->assertStringContainsString('<img', ImageText::clean($b->html));
    }

    public function test_locked_login_is_unlocked_by_staff_and_signs_in(): void
    {
        $c = $this->demo();
        $c->forceFill(['username' => 'demo.user', 'password' => Hash::make('right-password-1'), 'failed_logins' => 0, 'login_locked_at' => null])->saveQuietly();
        foreach (range(1, 5) as $i) {
            $this->post(route('myaccount.login.attempt'), ['login' => 'demo.user', 'password' => 'wrong'.$i]);
        }
        $this->assertNotNull($c->fresh()->login_locked_at);
        $this->post(route('myaccount.login.attempt'), ['login' => 'demo.user', 'password' => 'right-password-1'])->assertSessionHasErrors('login');
        $this->actingAs($this->user('csr@example.com'))->post(route('corral.customers.unlock-login', $c))->assertSessionHas('status');
        $this->assertNull($c->fresh()->login_locked_at);
        auth()->guard('web')->logout();
        $this->post(route('myaccount.login.attempt'), ['login' => 'demo.user', 'password' => 'right-password-1'])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) $c->fresh()->failed_logins);
    }

    public function test_changing_the_email_tells_the_old_address(): void
    {
        $c = $this->demo();
        $c->update(['email' => 'new.address@example.com']);
        $this->assertDatabaseHas('contact_logs', ['customer_id' => $c->id, 'template' => 'Email change notice']);
    }

    public function test_tickets_are_auto_tagged_and_filtered_by_tag(): void
    {
        $admin = $this->user('admin@example.com');
        $this->actingAs($admin)->post(route('ranger.auto-tags.store'), ['keyword' => 'meter box', 'tag' => 'Equipment'])->assertSessionHasNoErrors();
        $c = $this->demo();
        $t = SupportTicket::create(['customer_id' => $c->id, 'name' => $c->name, 'email' => 'x@example.com', 'subject' => 'Question', 'topic' => array_key_first(SupportTicket::TOPICS), 'channel' => 'My Account', 'status' => 'new', 'priority' => 'normal', 'last_activity_at' => now()]);
        $t->post('customer', 'The meter box door is broken');
        $this->assertContains('Equipment', $t->fresh()->tags);
        $this->get(route('ranger.tickets', ['tag' => 'Equipment']))->assertOk()->assertSee($t->number());
    }

    public function test_a_bad_rating_opens_a_follow_up_a_lead_closes(): void
    {
        $t = SupportTicket::whereIn('status', ['solved', 'closed'])->whereNull('rating')->firstOrFail();
        $t->update(['rating' => 'bad']);
        $f = RatingFollowup::where('support_ticket_id', $t->id)->firstOrFail();
        $this->actingAs($this->user('lead@example.com'))->get(route('ranger.bad-ratings'))->assertOk()->assertSee($t->number());
        $this->post(route('ranger.bad-ratings.resolve', $f), ['outcome' => 'called', 'note' => 'Called and apologized'])->assertSessionHas('status');
        $this->assertSame('done', $f->fresh()->status);
    }

    public function test_missed_call_from_the_phone_system_becomes_a_call_back(): void
    {
        config(['services.phone_hook.token' => 'test-token']);
        $this->withHeader('X-Phone-Token', 'test-token')->postJson(route('hooks.phone.missed'), ['phone' => '(713) 555-0188', 'wait_seconds' => 240])->assertOk();
        Artisan::call('et:missed-calls');
        $this->assertTrue(Callback::where('reason', 'Missed call')->where('phone', 'like', '%7135550188%')->exists());
        $this->actingAs($this->user('csr@example.com'))->get(route('corral.missed-calls'))->assertOk();
        $this->get(route('corral.callbacks'))->assertOk();
    }

    public function test_leads_see_wrap_up_time(): void
    {
        $this->actingAs($this->user('lead@example.com'))->get(route('corral.wrap-up'))->assertOk()->assertSee('Wrap-up');
    }

    public function test_on_call_person_gets_after_hours_alerts(): void
    {
        Mail::fake();
        $admin = $this->user('admin@example.com');
        $this->actingAs($admin)->post(route('sheriff.on-call.store'), ['user_id' => $admin->id, 'starts_on' => today()->subDay()->toDateString(), 'ends_on' => today()->addDay()->toDateString()])->assertSessionHas('status');
        $this->get(route('sheriff.on-call'))->assertOk()->assertSee($admin->name);
        config(['admin.on_call.days' => []]);   // every day counts as after hours
        OnCall::alert(collect(), 'backup', 'Backup failed', 'Test');
        $this->assertDatabaseHas('admin_notifications', ['user_id' => $admin->id, 'title' => 'On call: Backup failed']);
    }

    public function test_staff_confirm_policy_updates_and_admins_see_who_read(): void
    {
        $this->actingAs($this->user('admin@example.com'))->post(route('sheriff.policies.store'), ['title' => 'Test policy', 'body' => 'Read me.'])->assertRedirect();
        $p = PolicyUpdate::where('title', 'Test policy')->firstOrFail();
        $csr = $this->user('csr@example.com');
        $this->actingAs($csr)->get(route('corral.callbacks'))->assertSee('Please read:')->assertSee('Test policy');
        $this->get(route('admin.policies.show', $p))->assertOk()->assertSee("I've Read This", false);
        $this->post(route('admin.policies.confirm', $p))->assertRedirect();
        $this->assertFalse(PolicyUpdate::unreadFor($csr)->contains('id', $p->id));
        $this->get(route('corral.callbacks'))->assertDontSee('href="'.route('admin.policies.show', $p).'">Test policy</a>', false);
        $this->actingAs($this->user('admin@example.com'))->get(route('sheriff.policies.show', $p))->assertOk()->assertSee($csr->name);
    }

    public function test_lead_digest_emails_leads(): void
    {
        Mail::fake();
        $this->assertSame(0, Artisan::call('et:lead-digest'));
        $this->assertGreaterThan(0, LeadDigest::send());
    }

    public function test_link_check_finds_a_link_to_a_missing_page(): void
    {
        $b = ContentBlock::create(['name' => 'Links', 'slug' => 'links-test', 'html' => '<a href="/no-such-page-here">x</a> <a href="/get-to-learnin">ok</a>']);
        Page::create(['path' => 'link-test', 'title' => 'Link Test', 'status' => 'Published', 'site_id' => 1, 'content_primary_id' => $b->id]);
        config(['cms.link_check.external' => false]);
        $r = LinkCheck::run();
        $this->assertGreaterThan(0, $r['broken']);
        $this->actingAs($this->user('admin@example.com'))->get(route('lando.website-checks'))->assertOk()->assertSee('/no-such-page-here');
    }

    public function test_help_gaps_report_feeds_a_draft_article(): void
    {
        $this->actingAs($this->user('admin@example.com'))->post(route('lando.help-articles.run'))->assertRedirect();
        $item = HelpGapItem::where('status', 'open')->firstOrFail();
        $this->get(route('lando.help-articles'))->assertOk()->assertSee($item->issue);
        $this->post(route('lando.help-articles.draft', $item))->assertRedirect();
        $item->refresh();
        $this->assertSame('drafted', $item->status);
        $this->assertSame('Draft', $item->page->status);
        $this->assertStringStartsWith('get-to-learnin/', $item->page->path);
    }

    public function test_stale_article_can_be_marked_reviewed(): void
    {
        $p = HelpArticles::query()->firstOrFail();
        $p->forceFill(['reviewed_at' => now()->subYear()])->saveQuietly();
        $this->actingAs($this->user('admin@example.com'))->get(route('lando.help-articles'))->assertSee($p->title);
        $this->post(route('lando.help-articles.reviewed', $p))->assertSessionHas('status');
        $this->assertTrue($p->fresh()->reviewed_at->isToday());
    }

    public function test_scheduled_page_publishes_itself(): void
    {
        $p = Page::create(['path' => 'sched-test', 'title' => 'Sched', 'status' => 'Draft', 'site_id' => 1, 'publish_at' => now()->subMinute()]);
        Artisan::call('et:publish-scheduled');
        $this->assertSame('Published', $p->fresh()->status);
        $this->assertNull($p->fresh()->publish_at);
    }

    public function test_promo_ending_soon_warns_caboose_once(): void
    {
        $p = PromoCode::create(['code' => 'ENDSOON', 'description' => 'Test credit', 'credit' => 10, 'starts_on' => today()->subMonth(), 'ends_on' => today()->addDays(3), 'active' => true]);
        Artisan::call('et:promo-end-warnings');
        $this->assertNotNull($p->fresh()->end_warned_at);
        $this->assertDatabaseHas('admin_notifications', ['kind' => 'promo_ending', 'title' => 'Promo code ENDSOON ends '.$p->ends_on->format('D n/j')]);
    }

    public function test_spanish_customers_get_a_spanish_bill(): void
    {
        $c = Customer::whereHas('bills')->firstOrFail();
        $c->forceFill(['language' => 'Spanish'])->saveQuietly();
        $svg = BillPdf::build($c->bills()->latest('billed_on')->first()->setRelation('customer', $c))->svg();
        $this->assertStringContainsString('MONTO A PAGAR', $svg);
        $this->assertStringContainsString('Cargo por energ', $svg);
    }

    public function test_big_rate_change_needs_a_second_look(): void
    {
        $r = Rate::orderByDesc('id')->firstOrFail();
        $new = number_format($r->energy * 1.5, 3, '.', '');
        $body = ['effective_on' => today()->addDay()->toDateString(), 'rates' => [$r->plan_id => [$r->market_id => $new]]];
        $admin = $this->user('admin@example.com');
        $before = Rate::count();
        $this->actingAs($admin)->put(route('astro.rates.update'), $body)->assertSessionHasErrors('rates')->assertSessionHas('big_changes');
        $this->assertSame($before, Rate::count());
        $this->put(route('astro.rates.update'), $body + ['confirm_big' => 1])->assertSessionHasNoErrors();
        $this->assertSame($before + 1, Rate::count());
    }

    public function test_account_tools_preferred_name_pay_link_and_summary(): void
    {
        $c = $this->demo();
        $this->actingAs($this->user('csr@example.com'))->patch(route('corral.customers.preferred-name', $c), ['preferred_name' => 'Ace'])->assertSessionHas('status');
        $this->assertSame('Ace', $c->fresh()->preferred_name);
        $this->get(route('corral.customers.show', $c))->assertSee('Ace');
        $this->post(route('corral.customers.text-pay-link', $c))->assertSessionHas('status');
        $this->get(route('corral.customers.summary', $c))->assertOk()->assertSee($c->account);
    }

    public function test_weekly_usage_email_is_a_customer_choice(): void
    {
        $c = $this->demo();
        $c->forceFill(['weekly_usage_email' => true, 'weekly_usage_sent_at' => null])->saveQuietly();
        $this->assertTrue(WeeklyUsage::due()->contains('id', $c->id));
        $this->assertSame(0, Artisan::call('et:weekly-usage'));
    }
}
