<?php

namespace Tests\Ci;

use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\Page;
use App\Models\SupportTicket;
use App\Models\TicketMacro;
use App\Models\User;
use App\Support\AccountWatch;
use App\Support\MoveDate;
use App\Support\ServiceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Positive-positive for the newest tools: the right person, the right input, and it does what it says.
 */
#[Group('positive-positive')]
class NewFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function ticket(Customer $c, string $topic, int $hoursAgo): SupportTicket
    {
        $t = SupportTicket::create(['customer_id' => $c->id, 'name' => $c->name ?? 'Sample', 'email' => $c->email ?? 'sample@example.com', 'subject' => 'Question', 'topic' => $topic, 'status' => 'new']);
        $t->messages()->create(['author' => 'customer', 'body' => 'Hello?', 'created_at' => now()->subHours($hoursAgo)]);
        $t->forceFill(['created_at' => now()->subHours($hoursAgo)])->save();

        return $t->fresh();
    }

    public function test_watchers_hear_about_changes_on_an_account_they_watch(): void
    {
        $csr = $this->user('csr@example.com');
        $c = Customer::where('account', '1219000000')->firstOrFail();
        DB::table('account_watches')->where('user_id', $csr->id)->delete();
        $this->actingAs($csr)->post(route('corral.customers.watch', $c))->assertRedirect();
        $this->assertTrue(AccountWatch::watching($csr, $c));
        $this->post(route('admin.logout'));
        $this->ticket($c, 'billing', 0);
        $this->assertTrue(AdminNotification::where('user_id', $csr->id)->where('kind', 'watch')->exists());
        // Watching again stops it
        $this->actingAs($csr)->post(route('corral.customers.watch', $c));
        $this->assertFalse(AccountWatch::watching($csr, $c));
    }

    public function test_an_at_mention_in_a_note_tells_that_coworker(): void
    {
        $csr = $this->user('csr@example.com');
        $other = User::where('active', true)->where('id', '!=', $csr->id)->whereNotNull('name')->orderBy('id')->firstOrFail();
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $this->actingAs($csr)->post(route('corral.customers.notes', $c), ['body' => 'Please call back, @'.$other->name.'.'])->assertSessionHasNoErrors();
        $this->assertTrue(AdminNotification::where('user_id', $other->id)->where('kind', 'mention')->exists());
    }

    public function test_the_daily_cash_report_opens_and_staff_can_get_it_by_email(): void
    {
        $admin = $this->user('admin@example.com');
        $admin->forceFill(['cash_report_email' => false])->save();
        $this->actingAs($admin)->get(route('caboose.cash'))->assertOk()->assertSee('Daily Cash');
        $this->post(route('caboose.cash.subscribe'))->assertRedirect();
        $this->assertTrue((bool) $admin->fresh()->cash_report_email);
        $this->artisan('et:cash-report')->assertSuccessful();
    }

    public function test_customers_pick_when_autopay_runs(): void
    {
        $c = Customer::whereHas('paymentMethods', fn ($q) => $q->where('autopay', true)->whereNull('removed_at'))->firstOrFail();
        $this->post(route('myaccount.login.test', $c));
        $this->get(route('myaccount.methods'))->assertOk()->assertSee('When AutoPay Runs');
        $this->put(route('myaccount.autopay-days'), ['autopay_days_before' => 3])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(3, (int) $c->fresh()->autopay_days_before);
        $this->assertTrue($c->notes()->where('body', 'like', 'AutoPay set to run 3 days%')->exists());
    }

    public function test_each_ticket_topic_has_its_own_reply_deadline(): void
    {
        config(['corral.tickets.reply_hours' => ['outage' => 1, 'billing' => 8]]);
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $this->assertSame(2, $this->ticket($c, 'outage', 2)->overdueHours());
        $this->assertNull($this->ticket($c, 'billing', 2)->overdueHours());
        $this->assertSame(9, $this->ticket($c, 'billing', 9)->overdueHours());
        $admin = $this->user('admin@example.com');
        $this->actingAs($admin)->get(route('ranger.tickets.show', $this->ticket($c, 'billing', 1)))->assertOk()->assertSee('Reply due');
    }

    public function test_spanish_macros_are_used_for_spanish_reading_customers(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $m = TicketMacro::create(['name' => 'Gracias', 'body' => 'Thanks {first_name}', 'body_es' => 'Gracias {first_name}', 'active' => true]);
        $agent = $this->user('admin@example.com');
        $c->forceFill(['language' => 'English'])->save();
        $this->assertStringStartsWith('Thanks', $m->render($this->ticket($c, 'billing', 0), $agent));
        $c->forceFill(['language' => 'Spanish'])->save();
        $this->assertStringStartsWith('Gracias', $m->render($this->ticket($c->fresh(), 'billing', 0), $agent));
    }

    public function test_customers_see_when_staff_read_their_message(): void
    {
        $c = Customer::where('username', 'test.pastdue')->firstOrFail();
        $t = $this->ticket($c, 'billing', 1);
        $this->actingAs($this->user('admin@example.com'))->get(route('ranger.tickets.show', $t))->assertOk();
        $this->assertNotNull($t->messages()->where('author', 'customer')->first()->read_at);
        $this->post(route('admin.logout'));
        $this->post(route('myaccount.login.test', $c));
        $this->get(route('myaccount.support.show', $t))->assertOk()->assertSee('Read by our team');
    }

    public function test_customers_change_their_start_date_before_the_order_is_sent(): void
    {
        $c = Customer::where('status', 'like', 'Pending%')->get()->first(fn ($c) => MoveDate::changeable($c, ServiceOrder::for($c)));
        $this->assertNotNull($c);
        $c->forceFill(['username' => $c->username ?: 'ci.mover', 'password' => 'Ci-Password-2026!', 'email' => 'ci.mover@example.com'])->save();
        $this->post(route('myaccount.login.test', $c))->assertRedirect(route('myaccount.dashboard'));
        $this->get(route('myaccount.dashboard'))->assertOk()->assertSee('Change Date');
        $when = today()->addDays(14);
        $this->put(route('myaccount.move-date'), ['requested_start' => $when->toDateString()])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($c->fresh()->requested_start->isSameDay($when));
        $this->assertTrue($c->notes()->where('body', 'like', '%changed the requested start date%')->exists());
    }

    public function test_help_article_ratings_are_saved_and_reported_least_helpful_first(): void
    {
        $article = Page::where('path', 'like', 'get-to-learnin/%')->firstOrFail();
        $this->get('/'.$article->path)->assertOk()->assertSee('Was this helpful?');
        $this->post(route('article.rate', $article), ['helpful' => 0, 'comment' => 'Needed the fee amounts'])->assertRedirect();
        $this->assertTrue(DB::table('page_ratings')->where('page_id', $article->id)->where('comment', 'Needed the fee amounts')->exists());
        $this->actingAs($this->user('admin@example.com'))->get(route('lando.ratings'))->assertOk()->assertSee('Needed the fee amounts');
    }

    public function test_leads_keep_coaching_notes_and_tick_new_hire_steps(): void
    {
        $lead = $this->user('lead@example.com');
        $csr = $this->user('csr@example.com');
        $this->actingAs($lead)->get(route('admin.coaching'))->assertOk();
        $this->post(route('admin.coaching.notes', $csr), ['kind' => 'praise', 'body' => 'Calm on a hard call'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('admin.coaching.show', $csr))->assertOk()->assertSee('Calm on a hard call');
        DB::table('onboarding_steps')->where('user_id', $csr->id)->delete();
        $this->post(route('admin.coaching.step', [$csr, 'policies']))->assertRedirect();
        $this->assertTrue(DB::table('onboarding_steps')->where('user_id', $csr->id)->where('step', 'policies')->whereNotNull('done_at')->exists());
    }

    public function test_leads_are_told_when_someone_opens_a_coworkers_own_account(): void
    {
        $owner = $this->user('csr@example.com');
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $owner->forceFill(['customer_account' => $c->account])->save();
        $viewer = User::where('active', true)->whereNotIn('id', [$owner->id])->get()->first(fn ($u) => ! $u->isLead() && $u->hasPerm('corral') && str_ends_with($u->email, '@example.com'));
        $this->assertNotNull($viewer);
        $this->actingAs($viewer)->get(route('corral.customers.show', $c))->assertOk()->assertSee('Coworker\'s account', false);
        $this->assertTrue(AdminNotification::where('kind', 'coworker_account')->exists());
        $this->post(route('admin.logout'));
        $this->actingAs($this->user('lead@example.com'))->get(route('corral.coworker-views'))->assertOk()->assertSee($owner->name);
    }

    public function test_the_new_reports_open(): void
    {
        $admin = $this->user('admin@example.com');
        $this->actingAs($admin);
        $this->get(route('caboose.early-cancels'))->assertOk();
        $this->get(route('corral.disputes', ['age' => '31+', 'sort' => 'oldest']))->assertOk()->assertSee('Open Disputes by Age');
        $this->get(route('caboose.channels'))->assertOk()->assertSee('ending-soon', false);
        $this->get(route('corral.customers.index'))->assertOk()->assertSee('data-shortcuts', false);
    }
}
