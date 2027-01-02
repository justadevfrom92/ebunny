<?php

namespace Tests\Ci;

use App\Models\Customer;
use App\Models\PromoCode;
use App\Models\ShopCart;
use App\Models\ShopOrder;
use App\Models\ShopProduct;
use App\Models\User;
use App\Services\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Positive-positive for Shop promo codes: entered on the checkout page, taken off the order, set up in Caboose. */
#[Group('positive-positive')]
class ShopPromoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function withCart(): Customer
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        ShopCart::where('customer_id', $c->id)->delete();
        $sku = ShopProduct::where('cat', 'lighting')->where('active', true)->where('stock', true)->whereNull('limit_per_account')->orderBy('position')->value('sku');
        ShopCart::create(['customer_id' => $c->id, 'items' => [$sku => 2]]);

        return $c;
    }

    public function test_a_shop_code_on_the_checkout_page_comes_off_the_order(): void
    {
        $c = $this->withCart();
        $this->actingAs($c, 'customer')->get(route('myaccount.checkout'))->assertOk()->assertSee('Promo code');
        $this->from(route('myaccount.checkout'))->post(route('myaccount.checkout.promo'), ['promo' => 'shop10'])
            ->assertRedirect(route('myaccount.checkout'))->assertSessionHas('status', 'Promo code SHOP10 applied: 10% off.');
        $before = Cart::summarize(ShopCart::where('customer_id', $c->id)->value('items'), $c);
        $with = Cart::summarize(ShopCart::where('customer_id', $c->id)->value('items'), $c, PromoCode::lookup('SHOP10'));
        $off = round(($before['subtotal'] - $before['discount']) * 0.10, 2);
        $this->assertSame($off, $with['promo']['amount']);
        $this->assertEqualsWithDelta($before['total'] - $off - round($off * Cart::TAX, 2), $with['total'], 0.011);
        $this->get(route('myaccount.checkout'))->assertSee('Promo SHOP10')->assertSee('−$'.number_format($off, 2));
        $this->post(route('myaccount.checkout.place'), ['pay_with' => 'bill', 'ship' => 'service', 'agree' => 1])->assertRedirect();
        $o = ShopOrder::latest('id')->first();
        $this->assertSame('SHOP10', $o->promo_code);
        $this->assertEquals($off, (float) $o->promo_discount);
        $this->assertEquals($with['total'], (float) $o->total);
        $this->assertNull(session('shop_promo'));
        $this->get(route('myaccount.order', $o))->assertSee('Promo SHOP10');
    }

    public function test_the_code_box_is_only_on_the_checkout_page_and_can_be_removed(): void
    {
        $c = $this->withCart();
        $this->actingAs($c, 'customer')->get(route('shop.cart'))->assertOk()->assertDontSee('id="promo-code"', false);
        $this->from(route('myaccount.checkout'))->post(route('myaccount.checkout.promo'), ['promo' => 'SHOP10']);
        $this->get(route('shop.cart'))->assertDontSee('Promo SHOP10');
        $this->from(route('myaccount.checkout'))->post(route('myaccount.checkout.promo.remove'))->assertSessionHas('status', 'Promo code removed.');
        $this->get(route('myaccount.checkout'))->assertDontSee('Promo SHOP10')->assertSee('id="promo-code"', false);
    }

    public function test_caboose_sets_up_a_shop_code_with_a_percent_off(): void
    {
        $this->actingAs(User::where('email', 'finance@example.com')->firstOrFail())
            ->post(route('caboose.promos.save'), ['code' => 'lamps5', 'description' => '5% off lamps', 'applies_to' => 'shop', 'credit' => 0, 'percent_off' => 5, 'active' => 1])
            ->assertRedirect(route('caboose.channels'))->assertSessionHas('status', 'Promo code LAMPS5 saved. Customers enter it on the Shop checkout page.');
        $p = PromoCode::lookup('LAMPS5');
        $this->assertTrue($p->isShop());
        $this->assertSame('5% off', $p->offLabel());
        $this->get(route('caboose.channels'))->assertSee('Shop checkout')->assertSee('5% off');
    }
}
