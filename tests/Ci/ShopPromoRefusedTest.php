<?php

namespace Tests\Ci;

use App\Models\Customer;
use App\Models\PromoCode;
use App\Models\ShopCart;
use App\Models\ShopOrder;
use App\Models\ShopProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Positive-negative for Shop promo codes: codes that can't be used are turned away with the reason, and nothing comes off. */
#[Group('positive-negative')]
class ShopPromoRefusedTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function withCart(): Customer
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        ShopCart::where('customer_id', $c->id)->delete();
        ShopCart::create(['customer_id' => $c->id, 'items' => [ShopProduct::where('cat', 'lighting')->where('stock', true)->whereNull('limit_per_account')->value('sku') => 1]]);

        return $c;
    }

    public function test_unknown_ended_sign_up_and_first_order_codes_are_turned_away(): void
    {
        $c = $this->withCart();
        $this->assertTrue(ShopOrder::where('customer_id', $c->id)->exists());   // has ordered before
        $this->actingAs($c, 'customer')->from(route('myaccount.checkout'));
        foreach (['NOPE99' => 'NOPE99 is not a promo code we have. Check the spelling and try again.',
            'SUMMERSHOP' => 'SUMMERSHOP can\'t be used here: it ended '.today()->subMonths(3)->format('M j, Y').'.',
            'FALL25' => 'FALL25 can\'t be used here: it is for electricity sign-ups, not the Shop.',
            'GADGET15' => 'GADGET15 can\'t be used here: it is for a first Shop order only.'] as $code => $why) {
            $this->from(route('myaccount.checkout'))->post(route('myaccount.checkout.promo'), ['promo' => $code])->assertSessionHasErrors(['promo' => $why]);
            $this->assertNull(session('shop_promo'));
        }
        $this->from(route('myaccount.checkout'))->post(route('myaccount.checkout.promo'), ['promo' => ''])->assertSessionHasErrors(['promo' => 'Enter a promo code.']);
    }

    public function test_a_code_that_stops_working_before_the_order_is_placed_comes_off(): void
    {
        $c = $this->withCart();
        $this->actingAs($c, 'customer')->from(route('myaccount.checkout'))->post(route('myaccount.checkout.promo'), ['promo' => 'SHOP10'])->assertSessionHas('shop_promo', 'SHOP10');
        PromoCode::lookup('SHOP10')->update(['active' => false]);
        $n = ShopOrder::count();
        $this->from(route('myaccount.checkout'))->post(route('myaccount.checkout.place'), ['pay_with' => 'bill', 'ship' => 'service', 'agree' => 1])->assertSessionHasErrors('promo');
        $this->assertSame($n, ShopOrder::count());
    }

    public function test_a_shop_code_does_not_work_on_a_sign_up_and_caboose_refuses_bad_shop_codes(): void
    {
        $this->assertSame('it is for the Shop, not electricity sign-ups', PromoCode::lookup('SHOP10')->whyNot(['email' => 'nobody.here@example.com']));
        $fin = User::where('email', 'finance@example.com')->firstOrFail();
        $this->actingAs($fin)->post(route('caboose.promos.save'), ['code' => 'ZERO1', 'description' => 'x', 'applies_to' => 'shop', 'credit' => 0, 'active' => 1])->assertSessionHasErrors('credit');
        $this->post(route('caboose.promos.save'), ['code' => 'BOTH1', 'description' => 'x', 'applies_to' => 'shop', 'credit' => 5, 'percent_off' => 10, 'active' => 1])->assertSessionHasErrors('percent_off');
        $this->post(route('caboose.promos.save'), ['code' => 'SIGN1', 'description' => 'x', 'applies_to' => 'signup', 'credit' => 5, 'percent_off' => 10, 'active' => 1])->assertSessionHasErrors('percent_off');
        $this->assertDatabaseMissing('promo_codes', ['code' => 'ZERO1'])->assertDatabaseMissing('promo_codes', ['code' => 'BOTH1'])->assertDatabaseMissing('promo_codes', ['code' => 'SIGN1']);
    }
}
