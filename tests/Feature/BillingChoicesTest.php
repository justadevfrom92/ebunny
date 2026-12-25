<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WinBackOffer;
use App\Support\BillingChoices;
use App\Support\TextHours;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BillingChoicesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function cust(): Customer
    {
        return Customer::where('account', '1219000000')->firstOrFail();
    }

    public function test_customer_picks_a_due_day_and_holidays_move_it(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 15:00'));
        $c = $this->cust();
        $this->actingAs($c, 'customer')->get(route('myaccount.bills'))->assertOk()->assertSee('Bill Due Date')->assertSeeInOrder(['Save Due Date', 'weekend or holiday']);
        $this->put(route('myaccount.due-day'), ['day' => 29])->assertSessionHasErrors('day');
        $this->put(route('myaccount.due-day'), ['day' => 25])->assertRedirect();
        $this->assertSame(25, $c->fresh()->bill_due_day);

        // 12/25/2026 is a Friday: with Christmas on the list it moves to Monday 12/28
        Holiday::whereDate('date', '2026-12-25')->delete();
        Holiday::create(['date' => '2026-12-25', 'name' => 'Christmas Day', 'hold_texts' => true, 'move_due_dates' => true]);
        $this->assertSame('2026-12-28', BillingChoices::nextDue($c->fresh())->toDateString());
        $this->assertSame('Moved from Fri 12/25 (Christmas Day)', BillingChoices::movedNote($c->fresh()));
        $this->get(route('myaccount.bills'))->assertSee('Monday, December 28')->assertSee('Christmas Day');

        // Staff change it in Corral
        $this->actingAs(User::where('email', 'csr@example.com')->first(), 'web')->get(route('corral.customers.action', [$c, 'due-day']))->assertOk()->assertSee('the 25th of each month');
        $this->post(route('corral.customers.action.run', [$c, 'due-day']), ['day' => 10])->assertRedirect();
        $this->assertSame(10, $c->fresh()->bill_due_day);
        $this->get(route('corral.customers.show', $c))->assertSee('the 10th of each month');
    }

    public function test_holidays_hold_routine_texts(): void
    {
        $c = $this->cust();
        Holiday::whereDate('date', '2026-12-25')->delete();
        Holiday::create(['date' => '2026-12-25', 'name' => 'Christmas Day', 'hold_texts' => true, 'move_due_dates' => true]);
        // 10 AM Central on Christmas: closed; the next window is 12/26 at the start of their window
        $at = Carbon::parse('2026-12-25 16:00', 'UTC');
        $this->assertFalse(TextHours::open($c, $at));
        $this->assertSame('2026-12-26', TextHours::nextOpen($c, $at)->setTimezone('America/Chicago')->toDateString());

        $admin = User::where('email', 'admin@example.com')->first();
        $this->actingAs($admin, 'web')->get(route('sheriff.holidays'))->assertOk()->assertSee('Christmas Day');
        $this->post(route('sheriff.holidays.store'), ['date' => '2027-10-12', 'name' => 'Staff Training Day', 'hold_texts' => 1])->assertRedirect();
        $h = Holiday::where('name', 'Staff Training Day')->firstOrFail();
        $this->assertTrue($h->hold_texts);
        $this->assertFalse($h->move_due_dates);
        $this->post(route('sheriff.holidays.store'), ['date' => '2027-10-12', 'name' => 'Again'])->assertSessionHasErrors('date');
        $this->put(route('sheriff.holidays.update', $h), ['move_due_dates' => 1])->assertRedirect();
        $this->assertFalse($h->fresh()->hold_texts);
        $this->delete(route('sheriff.holidays.destroy', $h))->assertRedirect();
        $this->assertModelMissing($h);
    }

    public function test_balanced_billing_locks_in_the_average(): void
    {
        $c = $this->cust();
        [$amount, $bills] = BillingChoices::balanced($c);
        $this->assertSame((float) ceil($c->bills()->latest('billed_on')->limit(12)->pluck('amount')->avg()), $amount);
        $this->actingAs($c, 'customer')->get(route('myaccount.products'))->assertSee('Your monthly amount would be')->assertSee('$'.number_format($amount, 2));
        $this->post(route('myaccount.product.toggle', 'balanced-billing'), ['enroll' => 1])->assertRedirect();
        $this->assertEquals($amount, (float) $c->fresh()->balanced_amount);
        $this->get(route('myaccount.products'))->assertSee('You pay $'.number_format($amount, 2).' a month');
        $this->post(route('myaccount.product.toggle', 'balanced-billing'), ['enroll' => 0])->assertRedirect();
        $this->assertNull($c->fresh()->balanced_amount);

        // Not enough bills yet
        $new = Customer::whereHas('bills', null, '<', BillingChoices::MIN_BILLS)->whereNotNull('password')->first();
        if ($new) {
            $this->actingAs($new, 'customer')->post(route('myaccount.product.toggle', 'balanced-billing'), ['enroll' => 1])->assertSessionHasErrors('enroll');
        }
    }

    public function test_the_2027_federal_holidays_are_on_the_list(): void
    {
        $this->assertSame(11, Holiday::whereYear('date', 2027)->count());
        $this->assertSame('Independence Day (observed)', Holiday::whereDate('date', '2027-07-05')->value('name'));
        $this->assertSame('Christmas Day (observed)', Holiday::whereDate('date', '2027-12-24')->value('name'));
        $this->assertSame(0, WinBackOffer::where('active', false)->count(), 'both win-back emails are on');
        foreach (config('corral.weather_notices') as [$label, $subject, $text]) {
            $this->assertLessThanOrEqual(130, strlen($text), $label.' fits one text');
        }
    }
}
