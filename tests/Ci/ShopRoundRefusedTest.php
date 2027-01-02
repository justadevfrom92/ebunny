<?php

namespace Tests\Ci;

use App\Models\Customer;
use App\Models\ShopBundle;
use App\Models\ShopCart;
use App\Models\ShopOrder;
use App\Models\ShopProduct;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Positive-negative: the right person, wrong input → refused with a reason and nothing saved */
#[Group('positive-negative')]
class ShopRoundRefusedTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function demo(): Customer
    {
        return Customer::where('account', '1219000000')->firstOrFail();
    }

    private function sku(string $cat = 'lighting'): string
    {
        return ShopProduct::where('cat', $cat)->where('active', true)->where('stock', true)->whereNull('limit_per_account')->orderBy('position')->value('sku');
    }

    public function test_over_the_limit_is_refused_in_the_cart_checkout_and_corral(): void
    {
        $p = ShopProduct::where('cat', 'lighting')->where('stock', true)->orderBy('position')->firstOrFail();
        $p->update(['limit_per_account' => 1]);
        $c = $this->demo();
        ShopOrder::where('customer_id', $c->id)->delete();
        ShopCart::where('customer_id', $c->id)->delete();
        // Corral: already bought the 1 allowed
        $order = fn () => ShopOrder::create(['number' => 'SO-LIM'.uniqid(), 'customer_id' => $c->id, 'items' => [['sku' => $p->sku, 'name' => $p->name, 'qty' => 1, 'price' => 1, 'line' => 1, 'monthly' => false, 'stars' => 0]],
            'subtotal' => 1, 'tax' => 0, 'shipping' => 0, 'total' => 1, 'monthly' => 0, 'stars' => 0, 'pay_with' => 'bill', 'ship_to' => [], 'status' => 'Placed']);
        $first = $order();
        $n = ShopOrder::count();
        $this->actingAs($this->user('csr@example.com'))->post(route('corral.customers.shop.place', $c), ['qty' => [$p->sku => 1], 'pay_with' => 'bill', 'ship' => 'service', 'agree' => 1])->assertSessionHasErrors('qty');
        $this->assertSame($n, ShopOrder::count());
        $first->delete();
        auth()->guard('web')->logout();

        // The cart: the 2nd one isn't added
        $this->actingAs($c, 'customer')->postJson(route('shop.cart.add'), ['sku' => $p->sku])->assertOk();
        $this->postJson(route('shop.cart.add'), ['sku' => $p->sku])->assertStatus(422)->assertJsonFragment(['count' => 1]);
        // Checkout: an order placed since the item went in the cart uses up the limit
        $order();
        $n = ShopOrder::count();
        $this->post(route('myaccount.checkout.place'), ['pay_with' => 'bill', 'ship' => 'service', 'agree' => 1])->assertSessionHasErrors('cart');
        $this->assertSame($n, ShopOrder::count());
    }

    public function test_a_bundle_needs_two_products_and_savings_under_the_price(): void
    {
        $admin = $this->user('admin@example.com');
        $n = ShopBundle::count();
        $this->actingAs($admin)->post(route('corral.shop.bundles.store'), ['name' => 'One', 'skus' => [$this->sku()], 'savings' => 1])->assertSessionHasErrors('skus');
        $this->post(route('corral.shop.bundles.store'), ['name' => 'Too much', 'skus' => [$this->sku(), $this->sku('plugs')], 'savings' => 99999])->assertSessionHasErrors('savings');
        $this->post(route('corral.shop.bundles.store'), ['name' => 'Fake', 'skus' => ['NOPE-1', $this->sku()], 'savings' => 1])->assertSessionHasErrors('skus.0');
        $this->assertSame($n, ShopBundle::count());
    }

    public function test_a_bad_limit_is_refused(): void
    {
        $p = ShopProduct::orderBy('id')->firstOrFail();
        $data = $p->only(['sku', 'name', 'cat', 'price', 'stars', 'icon', 'blurb']) + ['stock' => 1, 'active' => 1];
        $this->actingAs($this->user('admin@example.com'))->put(route('corral.shop.update', $p), $data + ['limit_per_account' => 0])->assertSessionHasErrors('limit_per_account');
        $before = $p->limit_per_account;
        $this->put(route('corral.shop.update', $p), $data + ['limit_per_account' => 'lots'])->assertSessionHasErrors('limit_per_account');
        $this->assertSame($before, $p->fresh()->limit_per_account);
    }

    public function test_cart_link_needs_items_and_a_way_to_reach_the_customer(): void
    {
        $c = $this->demo();
        $csr = $this->user('csr@example.com');
        $this->actingAs($csr)->post(route('corral.customers.shop.cart-link', $c), ['qty' => [$this->sku() => 0]])->assertSessionHasErrors('qty');
        $c->forceFill(['phone' => null, 'email' => null])->saveQuietly();
        $this->post(route('corral.customers.shop.cart-link', $c), ['qty' => [$this->sku() => 1]])->assertSessionHasErrors('qty');
        $this->assertDatabaseMissing('contact_logs', ['customer_id' => $c->id, 'template' => 'Shop cart link']);
    }

    public function test_save_for_later_of_something_not_in_the_cart_is_not_found(): void
    {
        $c = $this->demo();
        ShopCart::where('customer_id', $c->id)->delete();
        $this->actingAs($c, 'customer')->post(route('shop.cart.save', 'NOPE-1'))->assertNotFound();
        $this->post(route('shop.saved.move', 'NOPE-1'))->assertNotFound();
    }

    public function test_answer_links_with_a_wrong_token_change_nothing(): void
    {
        $this->get(route('shop.arrived', [str_repeat('x', 32), 'yes']))->assertOk()->assertSee('doesn\'t work anymore', false);
        $this->get(route('callback.fixed', [str_repeat('x', 32), 'no']))->assertOk()->assertSee('doesn\'t work anymore', false);
        $this->get('/shop/order-arrived/'.str_repeat('x', 32).'/maybe')->assertNotFound();
    }

    public function test_others_cannot_reply_while_a_lead_has_the_ticket_locked(): void
    {
        $lead = User::where('active', true)->get()->first(fn ($u) => $u->isLead() && $u->hasPerm('ranger'));
        $t = SupportTicket::whereIn('status', ['open', 'new'])->whereNull('locked_by')->whereNull('assigned_to')->firstOrFail();
        $t->forceFill(['locked_by' => $lead->id, 'locked_at' => now()])->save();
        $n = $t->messages()->count();
        $this->actingAs($this->user('csr@example.com'))->post(route('ranger.tickets.reply', $t), ['body' => 'Hello there'])->assertSessionHasErrors('body');
        $this->assertSame($n, $t->messages()->count());
        $this->get(route('ranger.tickets.show', $t))->assertOk()->assertSee('They are the one replying to the customer.');
    }
}
