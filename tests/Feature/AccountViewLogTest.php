<?php

namespace Tests\Feature;

use App\Models\AccountView;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountViewLogTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_opening_an_account_is_logged_once_per_visit(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $csr = User::where('email', 'csr@example.com')->firstOrFail();
        $before = AccountView::where('customer_id', $c->id)->count();

        $this->actingAs($csr, 'web')->get(route('corral.customers.show', $c))->assertOk()->assertSee('View Log');
        $this->get(route('corral.customers.show', $c))->assertOk();
        $this->assertSame($before + 1, AccountView::where('customer_id', $c->id)->count());

        $this->travel(11)->minutes();
        $this->get(route('corral.customers.show', $c))->assertOk();
        $this->assertSame($before + 2, AccountView::where('customer_id', $c->id)->count());

        $this->get(route('corral.customers.view-log', $c))->assertOk()->assertSee('CSR Demo')->assertSee('Customer Service');
    }
}
