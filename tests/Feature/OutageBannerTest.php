<?php

namespace Tests\Feature;

use App\Models\SiteNotice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lando → Outage Banner: on and off across the website and My Account. */
class OutageBannerTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
    }

    public function test_turning_it_on_shows_it_on_every_website_page_and_off_removes_it(): void
    {
        $this->get('/plans.html')->assertOk()->assertDontSee('site-notice-outage', false);
        $this->actingAs($this->admin())->get(route('lando.notice'))->assertOk()->assertSee('Turn On the Banner');
        $this->post(route('lando.notice.store'), ['tone' => 'outage', 'title' => 'Power outage in north Houston', 'message' => 'Crews are working on it.',
            'link_label' => 'Outage map', 'link_url' => 'https://example.com/outages'])->assertRedirect(route('lando.notice'));
        $n = SiteNotice::latest('id')->first();
        $this->get(route('lando.notice'))->assertSee('On Now: Power outage in north Houston');

        auth()->logout();
        foreach (['/', '/plans.html', '/contact-us.html', '/shop', '/myaccount/login'] as $page) {
            $this->get($page)->assertOk()->assertSee('site-notice-outage', false)->assertSee('Power outage in north Houston')->assertSee('https://example.com/outages', false);
        }

        $this->actingAs($this->admin())->post(route('lando.notice.end', $n))->assertRedirect();
        auth()->logout();
        $this->get('/plans.html')->assertDontSee('Power outage in north Houston');
    }

    public function test_it_turns_itself_off_at_the_end_time_and_a_new_one_replaces_the_old(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('lando.notice.store'), ['tone' => 'info', 'title' => 'Office closed', 'message' => 'Back Monday.', 'ends_at' => now()->addHour()->format('Y-m-d\TH:i')]);
        $this->post(route('lando.notice.store'), ['tone' => 'outage', 'title' => 'Storm outages', 'message' => 'Many areas.']);
        $this->assertSame('Storm outages', SiteNotice::current()->title);
        $this->assertNotNull(SiteNotice::where('title', 'Office closed')->value('ended_at'));

        $this->post(route('lando.notice.store'), ['tone' => 'info', 'title' => 'Short one', 'message' => 'x', 'ends_at' => now()->addMinutes(30)->format('Y-m-d\TH:i')]);
        $this->travel(31)->minutes();
        $this->get('/plans.html')->assertDontSee('Short one');
        $this->post(route('lando.notice.store'), ['tone' => 'info', 'title' => 'Bad link', 'message' => 'x', 'link_url' => 'javascript:alert(1)'])->assertSessionHasErrors('link_url');
    }
}
