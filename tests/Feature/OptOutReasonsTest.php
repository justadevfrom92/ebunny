<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\OptOut;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Unsubscribe reasons: asked when a customer turns off marketing (My Account or Corral), reported in Rodeo. */
class OptOutReasonsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_my_account_opt_out_records_the_reason(): void
    {
        $c = Customer::where('marketing_opt_in', true)->firstOrFail();
        $this->post(route('myaccount.login.test', $c));
        $this->get(route('myaccount.profile'))->assertSee('Mind telling us why?');
        $this->put(route('myaccount.profile.update'), ['email' => $c->email, 'phone' => '(555) 555-0199', 'phone_type' => 'mobile', 'language' => 'English',
            'billing_street' => '1 Main St', 'billing_city' => 'Austin', 'billing_state' => 'TX', 'billing_zip' => '78701',
            'opt_out_reason' => 'too_many', 'opt_out_comment' => 'Every day'])->assertRedirect();
        $o = OptOut::where('customer_id', $c->id)->firstOrFail();
        $this->assertSame(['too_many', 'Every day', 'myaccount'], [$o->reason, $o->comment, $o->via]);
        $this->assertFalse($c->fresh()->marketing_opt_in);
    }

    public function test_corral_asks_the_reason_and_rodeo_reports_it(): void
    {
        $c = Customer::where('marketing_opt_in', true)->firstOrFail();
        $csr = User::where('email', 'csr@example.com')->first();
        $this->actingAs($csr)->get(route('corral.customers.contact-log', $c))->assertSee('Why is the customer opting out?');
        $this->post(route('corral.customers.marketing-toggle', $c))->assertSessionHasErrors('reason');
        $this->assertTrue($c->fresh()->marketing_opt_in);
        $this->post(route('corral.customers.marketing-toggle', $c), ['reason' => 'not_relevant', 'comment' => 'Has solar'])->assertRedirect();
        $this->assertFalse($c->fresh()->marketing_opt_in);
        $this->get(route('corral.customers.contact-log', $c))->assertSee('Not relevant to me')->assertSee('Has solar');
        $this->post(route('corral.customers.marketing-toggle', $c))->assertRedirect();   // opting back in needs no reason
        $this->assertTrue($c->fresh()->marketing_opt_in);

        $this->actingAs(User::where('email', 'admin@example.com')->first())->get(route('rodeo.emails.opt-outs'))->assertOk()
            ->assertSee('Too many emails or texts')->assertSee('Has solar')->assertSee('Corral · '.$csr->name);
        $this->get(route('rodeo.emails.opt-outs', ['reason' => 'not_relevant']))->assertSee('Has solar')->assertDontSee('My son signed me up');
    }
}
