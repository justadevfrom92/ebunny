<?php

namespace Tests\Feature;

use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\LeaveReason;
use App\Models\User;
use App\Models\WinBackOffer;
use App\Models\WinBackSend;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeavingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_staff_record_why_a_customer_leaves(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $csr = User::where('email', 'csr@example.com')->firstOrFail();
        $this->actingAs($csr, 'web')->get(route('corral.customers.action', [$c, 'move-out']))->assertOk()->assertSee('Why they&#039;re leaving', false)->assertSee('Found a lower price');
        $this->post(route('corral.customers.action.run', [$c, 'move-out']), ['date' => today()->addDays(5)->toDateString()])->assertSessionHasErrors('reason');
        $this->post(route('corral.customers.action.run', [$c, 'move-out']), ['date' => today()->addDays(5)->toDateString(), 'reason' => 'price'])->assertRedirect();
        $this->assertSame('price', LeaveReason::where('customer_id', $c->id)->latest('id')->value('reason'));

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->actingAs($admin, 'web')->get(route('rodeo.leave-reasons'))->assertOk()->assertSee('Found a lower price')->assertSee($c->account);
        $this->get(route('rodeo.leave-reasons', ['reason' => 'price']))->assertOk()->assertSee('Corral · CSR Demo');
    }

    public function test_customer_can_say_why_when_stopping_service(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $this->actingAs($c, 'customer')->post(route('myaccount.transfer.store'), ['step' => 1, 'kind' => 'stop'])->assertRedirect();
        $this->get(route('myaccount.transfer', ['step' => 2]))->assertSee('Why are you leaving? (optional)');
        $this->post(route('myaccount.transfer.store'), ['step' => 2, 'stop_date' => today()->addDays(10)->toDateString(), 'leave_reason' => 'solar', 'leave_comment' => 'Panels go up next month'])->assertRedirect();
        $this->post(route('myaccount.transfer.store'), ['step' => 4, 'agree' => 1])->assertRedirect();
        $r = LeaveReason::where('customer_id', $c->id)->latest('id')->firstOrFail();
        $this->assertSame(['solar', 'Panels go up next month', 'myaccount'], [$r->reason, $r->comment, $r->via]);
    }

    public function test_win_back_email_goes_once_when_turned_on(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $c->forceFill(['status' => 'Moved Out', 'marketing_opt_in' => true])->save();
        $c->forceFill(['updated_at' => now()->subDays(62)])->saveQuietly();
        $offer = WinBackOffer::where('days', 60)->firstOrFail();
        WinBackOffer::query()->update(['active' => false]);

        $this->artisan('et:win-back')->assertSuccessful();
        $this->assertSame(0, WinBackSend::count(), 'off: nothing goes');

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->actingAs($admin, 'web')->get(route('rodeo.win-back'))->assertOk()->assertSee('60 Days After Leaving');
        $this->put(route('rodeo.win-back.save', $offer), ['offer' => 'Come back for a $20 credit on your first bill.', 'promo_code' => 'WELCOME', 'active' => 1])->assertRedirect();
        $this->put(route('rodeo.win-back.save', $offer), ['offer' => 'x', 'promo_code' => 'NOPE', 'active' => 1])->assertSessionHasErrors('promo_code');

        $this->artisan('et:win-back');
        $this->artisan('et:win-back');
        $this->assertSame(1, WinBackSend::where('customer_id', $c->id)->count());
        $this->assertStringContainsString('Use code WELCOME', ContactLog::where('customer_id', $c->id)->where('template', 'Win-Back Offer (60 days)')->value('body'));
        $this->get(route('rodeo.win-back'))->assertSee($c->account);

        // Not to people who turned off marketing
        $other = Customer::where('id', '!=', $c->id)->whereNotNull('email')->firstOrFail();
        $other->forceFill(['status' => 'Moved Out', 'marketing_opt_in' => false])->save();
        $other->forceFill(['updated_at' => now()->subDays(61)])->saveQuietly();
        $this->artisan('et:win-back');
        $this->assertSame(0, WinBackSend::where('customer_id', $other->id)->count());
    }
}
