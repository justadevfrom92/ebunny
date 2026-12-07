<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferralsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_referrals_page_and_account_show_who_referred_whom(): void
    {
        $referrer = Customer::where('account', '1219000000')->firstOrFail();
        $referrer->update(['referral_code' => 'AVER0000']);
        $friend = Customer::where('id', '!=', $referrer->id)->where('status', 'Good - On Flow')->firstOrFail();
        $friend->update(['referred_by' => 'AVER0000']);
        $this->artisan('et:rewards-stars');

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->actingAs($admin, 'web')->get(route('rodeo.referrals'))->assertOk()->assertSee('Top Referrers')->assertSee($friend->account)->assertSee('AVER0000')->assertSee('50 given');
        $this->get(route('corral.customers.show', $friend))->assertSee('Referred By')->assertSee($referrer->account);
        $this->get(route('corral.customers.show', $referrer))->assertSee('AVER0000');
    }
}
