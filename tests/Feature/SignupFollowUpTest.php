<?php

namespace Tests\Feature;

use App\Models\Signup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SignupFollowUpTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_unfinished_sign_up_gets_one_email(): void
    {
        Mail::fake();
        $old = Signup::create(['token' => str_repeat('a', 48), 'step' => 'review', 'email' => 'sam.sample@example.com', 'data' => ['first_name' => 'Sam', 'last_name' => 'Sample']]);
        $old->forceFill(['created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)])->saveQuietly();
        $fresh = Signup::create(['token' => str_repeat('b', 48), 'step' => 'plan', 'email' => 'new.person@example.com', 'data' => []]);

        $this->artisan('et:signup-follow-ups')->assertSuccessful();
        $this->assertNotNull($old->fresh()->followed_up_at);
        $this->assertNull($fresh->fresh()->followed_up_at, 'too soon');
        $this->artisan('et:signup-follow-ups');

        $this->actingAs(User::where('email', 'admin@example.com')->firstOrFail(), 'web')->get(route('rodeo.signups'))->assertOk()->assertSee('sam.sample@example.com')->assertSee('Sam Sample');
        $this->get(route('checkout.resume', $old->token))->assertRedirect(route('checkout.about'));
    }
}
