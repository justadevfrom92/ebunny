<?php

namespace Tests\Feature;

use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\User;
use App\Support\SurveyEmails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Review Request: an email 30 days after a customer leaves asking for a review (Rodeo → Survey Emails). */
class ReviewRequestTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_sent_once_about_30_days_after_leaving(): void
    {
        config(['brand.review_url' => 'https://reviews.example.com/us']);
        $c = Customer::whereNotNull('email')->firstOrFail();
        $c->forceFill(['status' => 'Moved Out'])->save();
        Customer::whereKey($c->id)->update(['updated_at' => now()->subDays(10)]);
        $this->artisan('et:survey-emails');
        $this->assertFalse(ContactLog::where('customer_id', $c->id)->where('template', 'Review Request')->exists());   // too soon

        Customer::whereKey($c->id)->update(['updated_at' => now()->subDays(31)]);
        $this->assertTrue(SurveyEmails::due('review')->whereKey($c->id)->exists());
        $this->artisan('et:survey-emails');
        $log = ContactLog::where('customer_id', $c->id)->where('template', 'Review Request')->firstOrFail();
        $this->assertStringContainsString('leave us a review', $log->body);
        $this->artisan('et:survey-emails');
        $this->assertSame(1, ContactLog::where('customer_id', $c->id)->where('template', 'Review Request')->count());

        $this->actingAs(User::where('email', 'admin@example.com')->first())->get(route('rodeo.survey-emails'))->assertOk()
            ->assertSee('Review Request')->assertSee('https://reviews.example.com/us')->assertSee('Clicked');
    }
}
