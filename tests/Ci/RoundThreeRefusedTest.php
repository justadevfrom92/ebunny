<?php

namespace Tests\Ci;

use App\Models\ContentBlock;
use App\Models\Customer;
use App\Models\OnCallShift;
use App\Models\Page;
use App\Models\RatingFollowup;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\ImageText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Positive-negative: the right person, wrong input → refused with a reason and nothing saved */
#[Group('positive-negative')]
class RoundThreeRefusedTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_content_with_an_undescribed_image_is_refused(): void
    {
        $this->actingAs($this->user('admin@example.com'))->post(route('lando.blocks.store'), ['name' => 'Pic', 'slug' => 'pic-bad', 'html' => '<img src="/a.png">'])->assertSessionHasErrors('html');
        $this->assertFalse(ContentBlock::where('slug', 'pic-bad')->exists());
        $this->post(route('lando.blocks.store'), ['name' => 'Pic', 'slug' => 'pic-bad2', 'html' => '<img src="/a.png" alt="  ">'])->assertSessionHasErrors('html');
    }

    public function test_an_undescribed_image_is_not_shown(): void
    {
        $this->assertStringNotContainsString('<img', ImageText::clean('<p>x</p><img src="/a.png">'));
        $this->assertStringNotContainsString('<img', ImageText::clean('<img src="/a.png" alt="">'));
    }

    public function test_customer_photo_upload_without_a_description_is_refused(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $this->actingAs($c, 'customer')->post(route('myaccount.support.store'), ['topic' => array_key_first(SupportTicket::TOPICS), 'subject' => 'Photo', 'body' => 'See photo',
            'attachments' => [UploadedFile::fake()->image('meter.jpg')]])->assertSessionHasErrors('image_description');
        $this->assertFalse(SupportTicket::where('subject', 'Photo')->where('customer_id', $c->id)->exists());
    }

    public function test_sign_up_without_the_ssn_is_refused_and_the_ssn_is_never_flashed(): void
    {
        $this->post('/checkout/about', ['first_name' => 'Jo', 'last_name' => 'Test', 'email' => 'jo@example.com', 'phone' => '5555550100', 'phone_type' => 'mobile', 'language' => 'English'])
            ->assertSessionHasErrors('ssn_last4');
        $this->post('/checkout/about', ['first_name' => 'Jo', 'last_name' => 'Test', 'email' => 'bad', 'phone' => '5555550100', 'phone_type' => 'mobile', 'language' => 'English', 'ssn_last4' => '4321']);
        $this->assertNull(session()->getOldInput('ssn_last4'));
    }

    public function test_scheduling_a_page_in_the_past_is_refused(): void
    {
        $p = Page::where('status', 'Published')->whereNull('file')->firstOrFail();
        $this->actingAs($this->user('admin@example.com'))->put(route('lando.pages.update', $p), ['title' => $p->title, 'path' => $p->path, 'site_id' => $p->site_id, 'status' => 'Draft', 'publish_at' => now()->subDay()->format('Y-m-d\TH:i')])
            ->assertSessionHasErrors('publish_at');
    }

    public function test_bad_rating_follow_up_needs_an_outcome_and_note(): void
    {
        $t = SupportTicket::whereIn('status', ['solved', 'closed'])->whereNull('rating')->firstOrFail();
        $t->update(['rating' => 'bad']);
        $f = RatingFollowup::where('support_ticket_id', $t->id)->firstOrFail();
        $this->actingAs($this->user('lead@example.com'))->post(route('ranger.bad-ratings.resolve', $f), ['outcome' => 'nope'])->assertSessionHasErrors(['outcome', 'note']);
        $this->assertSame('open', $f->fresh()->status);
    }

    public function test_on_call_dates_must_be_in_order(): void
    {
        $admin = $this->user('admin@example.com');
        $this->actingAs($admin)->post(route('sheriff.on-call.store'), ['user_id' => $admin->id, 'starts_on' => today()->toDateString(), 'ends_on' => today()->subDay()->toDateString()])->assertSessionHasErrors('ends_on');
        $this->assertSame(0, OnCallShift::where('ends_on', today()->subDay())->count());
    }
}
