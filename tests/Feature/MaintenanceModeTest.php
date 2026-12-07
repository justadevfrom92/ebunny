<?php

namespace Tests\Feature;

use App\Models\MaintenanceWindow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lando → Maintenance Mode: My Account and sign-up pause with a message; the website shows a banner; the admin works. */
class MaintenanceModeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_on_pauses_my_account_and_sign_up_and_off_opens_them(): void
    {
        $admin = User::where('email', 'admin@example.com')->first();
        $this->actingAs($admin)->get(route('lando.maintenance'))->assertOk()->assertSee('Turn On Maintenance Mode');
        $this->post(route('lando.maintenance.on'), ['message' => 'Upgrading our billing system tonight.', 'ends_at' => now()->addHours(3)->format('Y-m-d\TH:i')])->assertRedirect();
        $this->get(route('lando.maintenance'))->assertSee('Maintenance Mode Is On');
        $this->get('/admin/corral')->assertOk();   // the admin keeps working

        auth()->logout();
        $this->get('/myaccount/login')->assertStatus(503)->assertSee('Upgrading our billing system tonight.')->assertSee('Back to the Website');
        $this->get('/checkout')->assertStatus(503);
        $this->get('/plans.html')->assertOk()->assertSee('Planned maintenance')->assertSee('Upgrading our billing system tonight.');

        $w = MaintenanceWindow::latest('id')->first();
        $this->actingAs($admin)->post(route('lando.maintenance.off', $w))->assertRedirect();
        auth()->logout();
        $this->get('/myaccount/login')->assertOk();
        $this->get('/plans.html')->assertDontSee('Planned maintenance');
    }

    public function test_it_ends_on_its_own_at_the_end_time(): void
    {
        $this->actingAs(User::where('email', 'admin@example.com')->first())->post(route('lando.maintenance.on'), ['message' => 'Short one', 'ends_at' => now()->addMinutes(30)->format('Y-m-d\TH:i')]);
        auth()->logout();
        $this->get('/myaccount/login')->assertStatus(503);
        $this->travel(31)->minutes();
        $this->get('/myaccount/login')->assertOk();
    }
}
