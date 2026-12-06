<?php

namespace Tests\Feature;

use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\ServiceAddress;
use App\Models\ZipRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** My Account → Transfer Service: the moving / stopping wizard. */
class MoveWizardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function signIn(): Customer
    {
        $c = Customer::where('status', 'Good - On Flow')->firstOrFail();
        $this->post(route('myaccount.login.test', $c));

        return $c;
    }

    public function test_moving_to_a_new_home_stops_and_starts_on_the_chosen_days(): void
    {
        $c = $this->signIn();
        $zip = (string) ZipRange::first()->zip_from;
        $stop = today()->addDays(10)->toDateString();
        $start = today()->addDays(8)->toDateString();   // a couple of days early, so there's no gap

        $this->get(route('myaccount.transfer'))->assertOk()->assertSee('What\'s changing?', false);
        $this->get(route('myaccount.transfer', ['step' => 3]))->assertSee('What\'s changing?', false);   // can't skip ahead
        $this->post(route('myaccount.transfer.store'), ['step' => 1, 'kind' => 'move'])->assertRedirect(route('myaccount.transfer', ['step' => 2]));
        $this->post(route('myaccount.transfer.store'), ['step' => 2, 'stop_date' => today()->toDateString()])->assertSessionHasErrors('stop_date');
        $this->post(route('myaccount.transfer.store'), ['step' => 2, 'stop_date' => $stop])->assertRedirect(route('myaccount.transfer', ['step' => 3]));
        $this->post(route('myaccount.transfer.store'), ['step' => 3, 'street' => '500 Oak St', 'city' => 'Houston', 'zip' => '00001', 'start_date' => $start])->assertSessionHasErrors('zip');
        $this->post(route('myaccount.transfer.store'), ['step' => 3, 'street' => '500 Oak St', 'unit' => '4B', 'city' => 'Houston', 'zip' => $zip, 'start_date' => today()->addDays(60)->toDateString()])->assertSessionHasErrors('start_date');
        $this->post(route('myaccount.transfer.store'), ['step' => 3, 'street' => '500 Oak St', 'unit' => '4B', 'city' => 'Houston', 'zip' => $zip, 'start_date' => $start])->assertRedirect(route('myaccount.transfer', ['step' => 4]));
        $this->get(route('myaccount.transfer', ['step' => 4]))->assertSee('500 Oak St #4B')->assertSee('Delivered by');
        $this->post(route('myaccount.transfer.store'), ['step' => 4])->assertSessionHasErrors('agree');
        $this->post(route('myaccount.transfer.store'), ['step' => 4, 'agree' => 1])->assertRedirect(route('myaccount.dashboard'));

        $old = ServiceAddress::where('customer_id', $c->id)->whereNotNull('service_end')->latest('id')->first();
        $this->assertSame($stop, $old->service_end->toDateString());
        $new = ServiceAddress::where('customer_id', $c->id)->latest('id')->first();
        $this->assertSame(['500 Oak St #4B', $start], [$new->street, $new->service_start->toDateString()]);
        $this->assertTrue(ContactLog::where('customer_id', $c->id)->where('template', 'Move confirmation')->exists());
        $this->assertNull(session('move'));
    }

    public function test_stopping_service_skips_the_new_home_step(): void
    {
        $c = $this->signIn();
        $stop = today()->addDays(5)->toDateString();
        $this->post(route('myaccount.transfer.store'), ['step' => 1, 'kind' => 'stop']);
        $this->post(route('myaccount.transfer.store'), ['step' => 2, 'stop_date' => $stop])->assertRedirect(route('myaccount.transfer', ['step' => 4]));
        $this->get(route('myaccount.transfer', ['step' => 4]))->assertSee('Stop My Service')->assertDontSee('Start service at');
        $this->post(route('myaccount.transfer.store'), ['step' => 4, 'agree' => 1])->assertRedirect(route('myaccount.dashboard'));
        $this->assertSame('Moved Out', $c->fresh()->status);
    }
}
