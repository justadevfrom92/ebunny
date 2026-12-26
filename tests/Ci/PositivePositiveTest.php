<?php

namespace Tests\Ci;

use App\Models\Customer;
use App\Models\Page;
use App\Models\User;
use App\Support\AccountWatch;
use App\Support\AdminMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Positive-positive: the right person opens every page they're allowed (menus, record pages, the website, My Account)
 * and the core everyday actions work.
 */
#[Group('positive-positive')]
class PositivePositiveTest extends TestCase
{
    use RefreshDatabase, RouteSweep;

    protected bool $seed = true;

    public static function staff(): array
    {
        return ['administrator' => ['admin@example.com'], 'CSR' => ['csr@example.com'], 'Lead' => ['lead@example.com']];
    }

    #[DataProvider('staff')]
    public function test_every_menu_page_opens_for(string $email): void
    {
        Http::fake(['*' => Http::response('', 503)]);
        $u = User::where('email', $email)->firstOrFail();
        $this->actingAs($u);
        $pages = collect(array_keys(config('admin.apps')))->filter(fn ($a) => $u->hasPerm($a))->push('account')
            ->flatMap(fn ($a) => collect(AdminMenu::sections($a))->flatten(1))->pluck('url')->unique();
        $this->assertGreaterThan(10, $pages->count());
        $problems = [];
        foreach ($pages as $url) {
            $res = $this->get($url);
            if ($res->getStatusCode() !== 200) {
                $problems[] = 'GET '.parse_url($url, PHP_URL_PATH).' answered '.$res->getStatusCode().($res->exception ? ': '.$res->exception->getMessage() : '');
            }
        }
        $this->assertNoProblems($problems, 'Menu pages that did not open for '.$email);
    }

    #[DataProvider('staff')]
    public function test_every_admin_page_with_a_sample_record_opens_without_errors_for(string $email): void
    {
        Http::fake(['*' => Http::response('', 503)]);
        $u = User::where('email', $email)->firstOrFail();
        $problems = [];
        $routes = $this->sweepRoutes('admin', ['GET'], ['admin.logout', 'admin.login*', '*.export', '*.download']);
        $this->assertGreaterThan(250, $routes->count(), 'The sweep found too few admin pages');
        foreach ($routes as [$m, $url, $name]) {
            $res = $this->actingAs($u)->get($url);
            if ($res->getStatusCode() >= 500) {
                $problems[] = "GET $url ($name) answered {$res->getStatusCode()}: ".($res->exception?->getMessage() ?? '');
            }
        }
        $this->assertNoProblems($problems, 'Admin pages that broke for '.$email);
    }

    public function test_every_my_account_page_opens_for_a_signed_in_customer(): void
    {
        $c = Customer::where('username', 'test.pastdue')->firstOrFail();
        $this->post(route('myaccount.login.test', $c));
        $problems = [];
        $routes = $this->sweepRoutes('myaccount', ['GET'], ['myaccount.logout', 'myaccount.login*']);
        $this->assertGreaterThan(25, $routes->count(), 'The sweep found too few My Account pages');
        foreach ($routes as [$m, $url, $name]) {
            $res = $this->get($url);
            $code = $res->getStatusCode();
            if ($code >= 500 || $code === 401) {
                $problems[] = "GET $url ($name) answered $code: ".($res->exception?->getMessage() ?? '');
            }
        }
        $this->assertNoProblems($problems, 'My Account pages that broke');
        foreach (['dashboard', 'bills', 'pay', 'methods', 'profile', 'plan', 'support', 'refer', 'messages'] as $page) {
            $this->get(route('myaccount.'.$page))->assertOk();
        }
    }

    public function test_the_website_pages_open(): void
    {
        foreach (['/', '/plans.html', '/business.html', '/contact-us.html', '/shop', '/outages', '/myaccount/login', '/admin/login'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (Page::where('status', 'Published')->where('path', 'like', 'get-to-learnin%')->pluck('path') as $path) {
            $this->get('/'.ltrim($path, '/'))->assertOk();
        }
    }

    public function test_staff_and_customers_sign_in_with_the_right_password(): void
    {
        $u = User::where('email', 'csr@example.com')->firstOrFail();
        $u->forceFill(['password' => 'Right-Password-2026!'])->save();
        $this->post(route('admin.login.attempt'), ['email' => $u->email, 'password' => 'Right-Password-2026!'])->assertRedirect();
        $this->assertAuthenticatedAs($u);
        $this->post(route('admin.logout'));

        $c = Customer::where('username', 'test.pastdue')->firstOrFail();
        $c->forceFill(['password' => 'Right-Password-2026!'])->save();
        $this->post(route('myaccount.login.attempt'), ['login' => $c->username, 'password' => 'Right-Password-2026!'])->assertRedirect();
        $this->assertAuthenticatedAs($c, 'customer');
    }

    public function test_everyday_staff_actions_work(): void
    {
        $csr = User::where('email', 'csr@example.com')->firstOrFail();
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $this->actingAs($csr)->post(route('corral.customers.notes', $c), ['body' => 'Called about the bill'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($c->notes()->where('body', 'Called about the bill')->exists());
        $this->post(route('corral.customers.tags.add', $c), ['tag' => 'CI check'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($c->tags()->where('tag', 'CI check')->exists());
        DB::table('account_watches')->where('user_id', $csr->id)->delete();
        $this->post(route('corral.customers.watch', $c))->assertRedirect();
        $this->assertTrue(AccountWatch::watching($csr, $c));
    }
}
