<?php

namespace Tests\Ci;

use App\Models\CoachingNote;
use App\Models\Customer;
use App\Models\Page;
use App\Models\User;
use App\Support\MoveDate;
use App\Support\ServiceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Positive-negative: the right person, the wrong input (empty forms, made-up values, dates out of range, wrong password).
 * Each is refused cleanly: no error page, a message saying what's wrong, and nothing saved.
 */
#[Group('positive-negative')]
class PositiveNegativeTest extends TestCase
{
    use RefreshDatabase, RouteSweep;

    protected bool $seed = true;

    /** Admin forms not sent empty here: signing out, acting as someone else, and live calls to outside services */
    private const SKIP = ['admin.logout', 'admin.login*', '*impersonat*', '*.switch*', 'sheriff.integrations.test*', 'admin.two-step.*'];

    public function test_every_admin_form_sent_empty_by_an_administrator_is_refused_or_handled_without_an_error(): void
    {
        Http::fake(['*' => Http::response('', 503)]);
        Mail::fake();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $routes = $this->sweepRoutes('admin', ['POST', 'PUT', 'PATCH', 'DELETE'], self::SKIP);
        $this->assertGreaterThan(250, $routes->count(), 'The sweep found too few admin forms');
        $problems = [];
        foreach ($routes as [$m, $url, $name]) {
            $res = $this->isolated(fn () => $this->actingAs($admin)->call($m, $url, []));
            if ($res->getStatusCode() >= 500) {
                $problems[] = "$m $url ($name) answered {$res->getStatusCode()}: ".($res->exception ? class_basename($res->exception).' '.str($res->exception->getMessage())->limit(140) : '');
            }
        }
        $this->assertNoProblems($problems, 'Admin forms that broke when sent empty');
    }

    public function test_every_admin_form_sent_junk_by_an_administrator_is_refused_or_handled_without_an_error(): void
    {
        Http::fake(['*' => Http::response('', 503)]);
        Mail::fake();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $junk = ['id' => 'abc', 'amount' => 'lots', 'date' => 'not-a-date', 'email' => 'not-an-email', 'status' => 'Nope', 'ids' => 'x', 'page' => -1,
            'body' => str_repeat('x', 20000), 'name' => ['array'], 'phone' => '12', 'zip' => 'ABCDE', 'starts_at' => 'tomorrowish', 'user_id' => 999999, 'customer_id' => 999999];
        $problems = [];
        foreach ($this->sweepRoutes('admin', ['POST', 'PUT', 'PATCH'], self::SKIP) as [$m, $url, $name]) {
            $res = $this->isolated(fn () => $this->actingAs($admin)->call($m, $url, $junk));
            if ($res->getStatusCode() >= 500) {
                $problems[] = "$m $url ($name) answered {$res->getStatusCode()}: ".($res->exception ? class_basename($res->exception).' '.str($res->exception->getMessage())->limit(140) : '');
            }
        }
        $this->assertNoProblems($problems, 'Admin forms that broke on junk input');
    }

    public function test_every_my_account_form_sent_empty_by_the_customer_is_refused_or_handled_without_an_error(): void
    {
        Http::fake(['*' => Http::response('', 503)]);
        Mail::fake();
        $c = Customer::where('username', 'test.pastdue')->firstOrFail();
        $this->post(route('myaccount.login.test', $c));
        $problems = [];
        foreach ($this->sweepRoutes('myaccount', ['POST', 'PUT', 'PATCH', 'DELETE'], ['myaccount.logout', 'myaccount.login*', 'myaccount.property', 'myaccount.close*']) as [$m, $url, $name]) {
            $res = $this->isolated(fn () => $this->call($m, $url, []));
            if ($res->getStatusCode() >= 500) {
                $problems[] = "$m $url ($name) answered {$res->getStatusCode()}: ".($res->exception ? class_basename($res->exception).' '.str($res->exception->getMessage())->limit(140) : '');
            }
        }
        $this->assertNoProblems($problems, 'My Account forms that broke when sent empty');
    }

    public function test_wrong_passwords_are_refused(): void
    {
        $u = User::where('email', 'csr@example.com')->firstOrFail();
        $this->post(route('admin.login.attempt'), ['email' => $u->email, 'password' => 'not-it'])->assertSessionHasErrors();
        $this->assertGuest();
        $c = Customer::where('username', 'test.pastdue')->firstOrFail();
        $this->post(route('myaccount.login.attempt'), ['login' => $c->username, 'password' => 'not-it'])->assertSessionHasErrors();
        $this->assertGuest('customer');
    }

    public function test_staff_notes_and_tags_with_bad_input_are_refused_and_not_saved(): void
    {
        $csr = User::where('email', 'csr@example.com')->firstOrFail();
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $before = $this->tableCounts();
        $this->actingAs($csr)->post(route('corral.customers.notes', $c), ['body' => ''])->assertSessionHasErrors('body');
        $this->post(route('corral.customers.notes', $c), ['body' => 'ok', 'category' => 'Made Up'])->assertSessionHasErrors('category');
        $this->post(route('corral.customers.tags.add', $c), ['tag' => ''])->assertSessionHasErrors('tag');
        $this->assertSame($before, $this->tableCounts());
    }

    public function test_autopay_timing_only_takes_the_offered_choices(): void
    {
        $c = Customer::where('username', 'test.pastdue')->firstOrFail();
        $this->post(route('myaccount.login.test', $c));
        foreach ([4, 30, -1, 'soon', ''] as $bad) {
            $this->put(route('myaccount.autopay-days'), ['autopay_days_before' => $bad])->assertSessionHasErrors('autopay_days_before');
        }
        $this->assertNull($c->fresh()->autopay_days_before);
    }

    public function test_a_start_date_too_soon_or_too_far_out_is_refused_and_a_sent_order_cannot_be_changed(): void
    {
        $c = Customer::where('status', 'like', 'Pending%')->get()->first(fn ($c) => MoveDate::changeable($c, ServiceOrder::for($c)));
        $this->assertNotNull($c, 'No sample customer whose order is still unsent');
        $c->forceFill(['requested_start' => today()->addDays(10)])->save();
        $c->forceFill(['username' => $c->username ?: 'ci.mover', 'password' => 'Ci-Password-2026!', 'email' => 'ci.mover@example.com'])->save();
        $this->post(route('myaccount.login.test', $c))->assertRedirect(route('myaccount.dashboard'));
        $this->put(route('myaccount.move-date'), ['requested_start' => today()->toDateString()])->assertSessionHasErrors('requested_start');
        $this->put(route('myaccount.move-date'), ['requested_start' => today()->addYear()->toDateString()])->assertSessionHasErrors('requested_start');
        $this->put(route('myaccount.move-date'), ['requested_start' => 'next week'])->assertSessionHasErrors('requested_start');
        $this->assertTrue($c->fresh()->requested_start->isSameDay(today()->addDays(10)));
        // Already sent to the utility: refused
        $active = Customer::where('status', 'Good - On Flow')->firstOrFail();
        $this->post(route('myaccount.logout'));
        $this->post(route('myaccount.login.test', $active));
        $this->put(route('myaccount.move-date'), ['requested_start' => today()->addDays(10)->toDateString()])->assertForbidden();
    }

    public function test_article_ratings_need_a_yes_or_no_and_only_help_articles_take_them(): void
    {
        $article = Page::where('path', 'like', 'get-to-learnin/%')->firstOrFail();
        $other = Page::where('path', 'not like', 'get-to-learnin%')->firstOrFail();
        $this->post(route('article.rate', $article), ['helpful' => 'maybe'])->assertSessionHasErrors('helpful');
        $this->post(route('article.rate', $article), ['helpful' => 0, 'comment' => str_repeat('x', 301)])->assertSessionHasErrors('comment');
        $this->post(route('article.rate', $other), ['helpful' => 1])->assertNotFound();
        $this->assertSame(0, DB::table('page_ratings')->where('visitor', '!=', 'seed')->whereIn('page_id', [$article->id, $other->id])->where('created_at', '>', now()->subMinute())->count());
    }

    public function test_coaching_notes_with_bad_input_are_refused_and_a_lead_cannot_coach_themselves(): void
    {
        $lead = User::where('email', 'lead@example.com')->firstOrFail();
        $csr = User::where('email', 'csr@example.com')->firstOrFail();
        $n = CoachingNote::count();
        $this->actingAs($lead)->post(route('admin.coaching.notes', $csr), ['kind' => 'yelling', 'body' => 'x'])->assertSessionHasErrors('kind');
        $this->post(route('admin.coaching.notes', $csr), ['kind' => 'praise', 'body' => ''])->assertSessionHasErrors('body');
        $this->post(route('admin.coaching.notes', $csr), ['kind' => 'follow_up', 'body' => 'x', 'follow_up_on' => today()->subDay()->toDateString()])->assertSessionHasErrors('follow_up_on');
        $this->post(route('admin.coaching.notes', $lead), ['kind' => 'praise', 'body' => 'Great job, me'])->assertForbidden();
        $this->assertSame($n, CoachingNote::count());
    }

    public function test_linking_staff_to_a_customer_account_that_does_not_exist_is_refused(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $csr = User::where('email', 'csr@example.com')->firstOrFail();
        $res = $this->actingAs($admin)->patch(route('sheriff.users.update', $csr), ['name' => $csr->name, 'email' => $csr->email, 'customer_account' => '0000000000'] + $csr->only(['role']));
        $res->assertSessionHasErrors('customer_account');
        $this->assertNull($csr->fresh()->customer_account);
    }
}
