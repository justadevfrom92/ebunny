<?php

namespace Tests\Feature;

use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutoPayFailuresTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function draft(Customer $c, string $status, int $daysAgo): Payment
    {
        return Payment::create(['customer_id' => $c->id, 'reference' => 'AP-T'.$daysAgo.$status, 'paid_on' => today()->subDays($daysAgo), 'amount' => 120, 'method' => 'Visa', 'source' => 'AutoPay', 'kind' => 'AutoPay', 'status' => $status]);
    }

    public function test_customer_hears_after_three_failures_in_a_row_once(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        Payment::where('customer_id', $c->id)->where('kind', 'AutoPay')->delete();
        $this->draft($c, 'Success', 40);
        $this->draft($c, 'Failed', 30);
        $this->draft($c, 'Failed', 20);
        $sent = fn () => ContactLog::where('customer_id', $c->id)->where('template', 'AutoPay - Failed')->count();

        $this->artisan('et:autopay-failures')->assertSuccessful();
        $this->assertSame(0, $sent(), 'two failures: not yet');

        $this->draft($c, 'Failed', 10);
        $this->artisan('et:autopay-failures');
        $this->assertSame(2, $sent(), 'third failure: one email and one text');
        $this->artisan('et:autopay-failures');
        $this->assertSame(2, $sent(), 'not again for the same run');

        $this->draft($c, 'Failed', 5);
        $this->artisan('et:autopay-failures');
        $this->assertSame(2, $sent(), 'a fourth failure is the same run');

        $this->actingAs(User::where('email', 'csr@example.com')->first(), 'web')->get(route('corral.customers.show', $c))->assertSee('AutoPay failing')->assertSee('The last 4 AutoPay payments failed');

        // A good payment, then three new failures: they hear again
        $this->draft($c, 'Success', 4);
        foreach ([3, 2, 1] as $d) {
            $this->draft($c, 'Failed', $d);
        }
        $this->artisan('et:autopay-failures');
        $this->assertSame(4, $sent());
    }
}
