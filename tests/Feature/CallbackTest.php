<?php

namespace Tests\Feature;

use App\Models\Callback;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CallbackTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_customer_books_and_staff_work_a_call_back(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 16:00', 'UTC'));   // Monday 10 AM Central
        $c = Customer::where('account', '1219000000')->firstOrFail();
        Callback::where('customer_id', $c->id)->delete();
        $days = Callback::days();
        $this->assertArrayHasKey('2026-12-07', $days, 'today still has times');
        $this->assertArrayNotHasKey('2026-12-12', $days, 'no Saturdays');
        $this->assertFalse(Callback::slots('2026-12-07')->has('09:00'), 'past times are gone');

        $this->actingAs($c, 'customer')->get(route('myaccount.support'))->assertOk()->assertSee('Request a Call Back');
        $this->post(route('myaccount.callback'), ['day' => '2026-12-07', 'window' => '08:00', 'reason' => 'Billing question', 'phone' => '(512) 555-0100'])->assertSessionHasErrors('window');
        $this->post(route('myaccount.callback'), ['day' => '2026-12-12', 'window' => '10:00', 'reason' => 'Billing question', 'phone' => '(512) 555-0100'])->assertSessionHasErrors('day');
        $this->post(route('myaccount.callback'), ['day' => '2026-12-08', 'window' => '14:00', 'reason' => 'Payment help', 'phone' => '(512) 555-0100', 'details' => 'About my last bill'])->assertRedirect();
        $cb = Callback::where('customer_id', $c->id)->firstOrFail();
        $this->assertSame('2026-12-08 20:00', $cb->call_at->format('Y-m-d H:i'));
        $this->assertSame('Tue 12/8 between 2:00 PM and 4:00 PM Central', $cb->whenLabel());
        $this->get(route('myaccount.support'))->assertSee('Tue 12/8 between 2:00 PM and 4:00 PM Central')->assertSee('Cancel Call Back');

        $csr = User::where('email', 'csr@example.com')->firstOrFail();
        $this->actingAs($csr, 'web')->get(route('corral.callbacks'))->assertOk()->assertSee('#'.$cb->id)->assertSee('About my last bill');
        $this->put(route('corral.callbacks.update', $cb), ['status' => 'done', 'outcome' => 'Explained the bill'])->assertRedirect();
        $this->assertSame('done', $cb->fresh()->status);
        $this->assertTrue($c->notes()->where('action', 'Call Back')->exists());

        // Staff book one from the account; the customer cancels it
        $this->post(route('corral.customers.action.run', [$c, 'schedule-callback']), ['day' => '2026-12-09', 'time' => '08:00', 'reason' => 'Moving'])->assertRedirect();
        $cb2 = Callback::open()->where('customer_id', $c->id)->firstOrFail();
        $this->assertSame('corral', $cb2->via);
        $this->actingAs($c, 'customer')->delete(route('myaccount.callback.cancel', $cb2))->assertRedirect();
        $this->assertSame('cancelled', $cb2->fresh()->status);
    }
}
