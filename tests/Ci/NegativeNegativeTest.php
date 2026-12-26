<?php

namespace Tests\Ci;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Negative-negative: the wrong person (signed out, a customer, staff without the app or not a Lead) tries every page
 * and every form. Each one is blocked (sent to sign in, sent away or refused) and nothing in the database changes.
 */
#[Group('negative-negative')]
class NegativeNegativeTest extends TestCase
{
    use RefreshDatabase, RouteSweep;

    protected bool $seed = true;

    /** Admin pages anyone may open signed out: the sign-in pages themselves */
    private const PUBLIC_ADMIN = ['admin.login', 'admin.login.*', 'admin.password.*', 'admin.two-step.*', 'admin.logout'];

    /** My Account pages anyone may open signed out: sign-in, sign-up, password reset, unsubscribe links, QuickPay (account number + ZIP) */
    private const PUBLIC_MYACCOUNT = ['myaccount.login', 'myaccount.login.*', 'myaccount.register*', 'myaccount.password.*', 'myaccount.forgot*', 'myaccount.reset*', 'myaccount.logout', 'myaccount.two-step.*', 'myaccount.verify*', 'myaccount.unsubscribe*', 'myaccount.username*', 'myaccount.quickpay*'];

    private function blocked($res): bool
    {
        $code = $res->getStatusCode();

        // 429: too many tries, also refused before anything runs
        return in_array($code, [401, 403, 404, 405, 419, 429], true) || ($code >= 300 && $code < 400);
    }

    public function test_signed_out_visitors_are_blocked_from_every_admin_page(): void
    {
        $problems = [];
        $routes = $this->sweepRoutes('admin', ['GET'], self::PUBLIC_ADMIN);
        $this->assertGreaterThan(250, $routes->count(), 'The sweep found too few routes');
        foreach ($routes as [$m, $url, $name]) {
            $res = $this->get($url);
            if (! $this->blocked($res)) {
                $problems[] = "$m $url ($name) answered {$res->getStatusCode()}";
            }
        }
        $this->assertNoProblems($problems, 'Admin pages a signed-out visitor could open');
    }

    public function test_signed_out_visitors_cannot_change_anything_in_the_admin(): void
    {
        $before = $this->tableCounts();
        $problems = [];
        $routes = $this->sweepRoutes('admin', ['POST', 'PUT', 'PATCH', 'DELETE'], self::PUBLIC_ADMIN);
        $this->assertGreaterThan(250, $routes->count(), 'The sweep found too few routes');
        foreach ($routes as [$m, $url, $name]) {
            $res = $this->call($m, $url, ['name' => 'x', 'body' => 'x', 'amount' => 1]);
            if (! $this->blocked($res)) {
                $problems[] = "$m $url ($name) answered {$res->getStatusCode()}";
            }
        }
        $this->assertNoProblems($problems, 'Admin forms a signed-out visitor could send');
        $this->assertSame($before, $this->tableCounts(), 'A signed-out visitor changed the database');
    }

    public function test_signed_out_visitors_are_blocked_from_my_account(): void
    {
        $before = $this->tableCounts();
        $problems = [];
        $routes = $this->sweepRoutes('myaccount', ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], self::PUBLIC_MYACCOUNT);
        $this->assertGreaterThan(40, $routes->count(), 'The sweep found too few routes');
        foreach ($routes as [$m, $url, $name]) {
            $res = $this->call($m, $url, ['amount' => 1]);
            if (! $this->blocked($res)) {
                $problems[] = "$m $url ($name) answered {$res->getStatusCode()}";
            }
        }
        $this->assertNoProblems($problems, 'My Account pages a signed-out visitor could open or send');
        $this->assertSame($before, $this->tableCounts(), 'A signed-out visitor changed the database');
    }

    public function test_a_signed_in_customer_is_blocked_from_the_admin(): void
    {
        $c = Customer::where('username', 'test.pastdue')->firstOrFail();
        $this->post(route('myaccount.login.test', $c));
        $problems = [];
        $routes = $this->sweepRoutes('admin', ['GET'], self::PUBLIC_ADMIN);
        $this->assertGreaterThan(250, $routes->count(), 'The sweep found too few routes');
        foreach ($routes as [$m, $url, $name]) {
            $res = $this->get($url);
            if (! $this->blocked($res)) {
                $problems[] = "$m $url ($name) answered {$res->getStatusCode()}";
            }
        }
        $this->assertNoProblems($problems, 'Admin pages a customer could open');
    }

    public function test_staff_are_kept_out_of_apps_they_do_not_have(): void
    {
        $csr = User::where('email', 'csr@example.com')->firstOrFail();
        $missing = collect(array_keys(config('admin.apps')))->reject(fn ($a) => $csr->hasPerm($a));
        $this->assertNotEmpty($missing, 'The sample CSR has every app, so this check has nothing to try');
        $before = $this->tableCounts();
        $problems = [];
        foreach ($missing as $app) {
            foreach ($this->sweepRoutes('admin/'.$app.'/', ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']) as [$m, $url, $name]) {
                $res = $this->actingAs($csr)->call($m, $url, ['name' => 'x', 'body' => 'x', 'amount' => 1]);
                if (! $this->blocked($res)) {
                    $problems[] = "$m $url ($name) answered {$res->getStatusCode()} for the CSR (no $app access)";
                }
            }
        }
        $this->assertNoProblems($problems, 'App pages staff could open without the app');
        $this->assertSame($before, $this->tableCounts(), 'Staff without the app changed the database');
    }

    public function test_lead_only_pages_are_blocked_for_staff_who_are_not_leads(): void
    {
        $csr = User::where('email', 'csr@example.com')->firstOrFail();
        $this->assertFalse($csr->isLead());
        $leadOnly = collect(config('admin.apps'))->map(fn ($a) => $a['menu'] ?? [])->push(config('admin.account.menu'))->flatten(1)->flatten(1)
            ->filter(fn ($i) => is_array($i) && ($i[4] ?? null) === 'leads')->pluck(1)->unique()->values();
        $this->assertNotEmpty($leadOnly);
        $problems = [];
        foreach ($leadOnly as $name) {
            $res = $this->actingAs($csr)->get(route($name));
            if (! $this->blocked($res)) {
                $problems[] = 'GET '.route($name, [], false)." ($name) answered {$res->getStatusCode()} for a CSR";
            }
        }
        $this->assertNoProblems($problems, 'Lead-only pages a CSR could open');

        // Lead-only account actions
        $c = Customer::where('account', '1219000000')->firstOrFail();
        foreach (config('corral.lead_only_actions') as $action) {
            $before = $this->tableCounts();
            $res = $this->actingAs($csr)->post(route('corral.customers.action.run', [$c, $action]), []);
            $this->assertTrue($this->blocked($res), "The CSR could run the Lead-only action $action ({$res->getStatusCode()})");
            $this->assertSame($before, $this->tableCounts(), "The Lead-only action $action changed the database for a CSR");
        }
    }

    public function test_a_disabled_staff_member_is_signed_out(): void
    {
        $csr = User::where('email', 'csr@example.com')->firstOrFail();
        $csr->forceFill(['active' => false])->save();
        $this->actingAs($csr)->get(route('corral.customers.index'))->assertRedirect(route('admin.login'));
    }
}
