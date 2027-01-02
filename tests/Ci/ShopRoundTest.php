<?php

namespace Tests\Ci;

use App\Models\AdminNotification;
use App\Models\Callback;
use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\Page;
use App\Models\ShopBundle;
use App\Models\ShopCart;
use App\Models\ShopOrder;
use App\Models\ShopProduct;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Cart;
use App\Support\CallbackFixed;
use App\Support\ShopFollowUps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Positive-positive for: carts kept on the account, Save for Later, cart reminder email, bundles, per-account limits,
 * staff filling a cart and texting the link, unshipped alerts, Shop Sales, invoice PDF, often bought with,
 * out-of-stock last, "did it arrive?", open shop orders on the account page, who last edited a page,
 * "was this fixed?" after a call back, and a Lead's ticket lock.
 */
#[Group('positive-positive')]
class ShopRoundTest extends TestCase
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

    public function test_a_signed_in_cart_is_kept_on_the_account_and_a_guest_cart_moves_onto_it(): void
    {
        $c = $this->demo();
        ShopCart::where('customer_id', $c->id)->delete();
        $sku = $this->sku();
        $this->postJson(route('shop.cart.add'), ['sku' => $sku, 'qty' => 2])->assertOk();   // signed out: session
        $this->actingAs($c, 'customer');
        $this->get(route('shop.cart'))->assertOk()->assertSee(ShopProduct::where('sku', $sku)->value('name'));
        $this->assertSame([$sku => 2], ShopCart::where('customer_id', $c->id)->value('items'));
        $this->postJson(route('shop.cart.add'), ['sku' => $this->sku('plugs')])->assertOk()->assertJson(['count' => 3]);
        // A new browser (new session), same account: the cart is there
        $this->flushSession();
        $this->actingAs($c, 'customer')->get(route('shop.cart'))->assertSee(ShopProduct::where('sku', $this->sku('plugs'))->value('name'));
    }

    public function test_save_for_later_and_move_back(): void
    {
        $c = $this->demo();
        $sku = $this->sku();
        $this->actingAs($c, 'customer')->postJson(route('shop.cart.add'), ['sku' => $sku])->assertOk();
        $this->post(route('shop.cart.save', $sku))->assertRedirect(route('shop.cart'));
        $cart = ShopCart::where('customer_id', $c->id)->first();
        $this->assertArrayNotHasKey($sku, $cart->items);
        $this->assertContains($sku, $cart->saved);
        $this->get(route('shop.cart'))->assertSee('Saved for later');
        $this->post(route('shop.saved.move', $sku))->assertSessionHas('status', 'Moved to your cart.');
        $this->assertSame(1, $cart->fresh()->items[$sku]);
        $this->assertNotContains($sku, $cart->fresh()->saved);
    }

    public function test_a_left_cart_gets_one_reminder_email(): void
    {
        $c = $this->demo();
        $c->forceFill(['marketing_opt_in' => true, 'balance' => 0])->saveQuietly();
        ShopCart::where('customer_id', $c->id)->delete();
        $cart = ShopCart::create(['customer_id' => $c->id, 'items' => [$this->sku() => 1]]);
        $cart->forceFill(['updated_at' => now()->subHours(30)])->saveQuietly();
        Artisan::call('et:shop-cart-reminders');
        $this->assertDatabaseHas('contact_logs', ['customer_id' => $c->id, 'template' => 'Shop cart reminder', 'channel' => 'Email']);
        $this->assertNotNull($cart->fresh()->reminded_at);
        Artisan::call('et:shop-cart-reminders');
        $this->assertSame(1, ContactLog::where('customer_id', $c->id)->where('template', 'Shop cart reminder')->count());
    }

    public function test_a_bundle_takes_its_savings_off_the_cart_and_the_order(): void
    {
        $a = $this->sku();
        $b = $this->sku('plugs');
        ShopBundle::query()->delete();
        ShopBundle::create(['name' => 'Test Pair', 'skus' => [$a, $b], 'savings' => 4, 'active' => true]);
        $sum = Cart::summarize([$a => 2, $b => 1]);
        $this->assertSame(4.0, $sum['discount']);
        $this->assertEqualsWithDelta(round(($sum['subtotal'] - 4) * 1.0825, 2), $sum['total'], 0.011);
        $c = $this->demo();
        $this->actingAs($this->user('csr@example.com'))->post(route('corral.customers.shop.place', $c), ['qty' => [$a => 1, $b => 1], 'pay_with' => 'bill', 'ship' => 'service', 'agree' => 1])->assertSessionHasNoErrors();
        $o = ShopOrder::latest('id')->first();
        $this->assertSame('4.00', (string) $o->discount);
        $this->assertSame('Test Pair', $o->bundles[0]['name']);
        $this->get(route('corral.shop.orders.show', $o))->assertOk()->assertSee('Bundle: Test Pair');
    }

    public function test_corral_sets_a_per_account_limit_and_the_cart_holds_to_it(): void
    {
        $p = ShopProduct::where('cat', 'lighting')->where('stock', true)->orderBy('position')->firstOrFail();
        $data = $p->only(['sku', 'name', 'cat', 'price', 'stars', 'icon', 'blurb']) + ['stock' => 1, 'active' => 1, 'limit_per_account' => 2];
        $this->actingAs($this->user('admin@example.com'))->put(route('corral.shop.update', $p), $data)->assertSessionHasNoErrors();
        $this->assertSame(2, (int) $p->fresh()->limit_per_account);
        $c = $this->demo();
        ShopOrder::where('customer_id', $c->id)->delete();
        ShopCart::where('customer_id', $c->id)->delete();
        $this->actingAs($c, 'customer')->postJson(route('shop.cart.add'), ['sku' => $p->sku, 'qty' => 5])->assertOk()->assertJsonFragment(['count' => 2]);
        $this->get(route('shop.show', strtolower($p->sku)))->assertSee('2 per account');
    }

    public function test_staff_fill_the_cart_and_text_the_link(): void
    {
        $c = $this->demo();
        $c->forceFill(['phone' => '5125550100', 'phone_type' => 'mobile'])->saveQuietly();
        $sku = $this->sku();
        $this->actingAs($this->user('csr@example.com'))->post(route('corral.customers.shop.cart-link', $c), ['qty' => [$sku => 3]])
            ->assertRedirect(route('corral.customers.show', $c))->assertSessionHas('status');
        $cart = ShopCart::where('customer_id', $c->id)->first();
        $this->assertSame([$sku => 3], $cart->items);
        $this->assertSame($this->user('csr@example.com')->id, $cart->filled_by);
        $this->assertDatabaseHas('contact_logs', ['customer_id' => $c->id, 'template' => 'Shop cart link', 'channel' => 'SMS']);
        $this->get(route('corral.customers.show', $c))->assertSee('In their cart now:');
    }

    public function test_unshipped_orders_alert_corral_once(): void
    {
        $o = ShopOrder::where('status', 'Placed')->firstOrFail();
        $o->forceFill(['created_at' => now()->subDays(8), 'unshipped_alerted_at' => null])->saveQuietly();
        Artisan::call('et:shop-unshipped');
        $this->assertTrue(AdminNotification::where('kind', 'shop_orders')->where('title', 'like', '%'.$o->number.'%')->exists());
        $this->assertNotNull($o->fresh()->unshipped_alerted_at);
    }

    public function test_shop_sales_and_bundles_pages(): void
    {
        $admin = $this->user('admin@example.com');
        $this->actingAs($admin)->get(route('corral.shop.sales'))->assertOk()->assertSee('By Product');
        $this->get(route('corral.shop.sales', ['month' => now()->format('Y-m')]))->assertOk();
        $this->get(route('corral.shop.bundles'))->assertOk()->assertSee('Thermostat + Surge Protection');
        $this->post(route('corral.shop.bundles.store'), ['name' => 'New Pair', 'skus' => [$this->sku(), $this->sku('plugs')], 'savings' => 2, 'active' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(ShopBundle::where('name', 'New Pair')->exists());
    }

    public function test_invoice_pdf_for_the_customer_and_corral(): void
    {
        $o = ShopOrder::firstOrFail();
        $o->update(['customer_id' => $this->demo()->id]);
        $this->actingAs($this->user('csr@example.com'))->get(route('corral.shop.orders.invoice', $o))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        auth()->guard('web')->logout();
        $this->actingAs($this->demo(), 'customer')->get(route('myaccount.order.invoice', $o))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('myaccount.order', $o))->assertSee('Invoice (PDF)');
    }

    public function test_often_bought_with_and_out_of_stock_last(): void
    {
        $a = $this->sku();
        $b = $this->sku('plugs');
        $c = $this->demo();
        foreach ([1, 2] as $n) {
            ShopOrder::create(['number' => 'SO-T'.$n, 'customer_id' => $c->id, 'items' => [['sku' => $a, 'name' => 'A', 'qty' => 1, 'price' => 1, 'line' => 1, 'monthly' => false, 'stars' => 0], ['sku' => $b, 'name' => 'B', 'qty' => 1, 'price' => 1, 'line' => 1, 'monthly' => false, 'stars' => 0]],
                'subtotal' => 2, 'tax' => 0, 'shipping' => 0, 'total' => 2, 'monthly' => 0, 'stars' => 0, 'pay_with' => 'bill', 'ship_to' => [], 'status' => 'Delivered']);
        }
        $this->get(route('shop.show', strtolower($a)))->assertOk()->assertSee('Often bought with')->assertSee(ShopProduct::where('sku', $b)->value('name'));
        // Out of stock goes to the end of the list
        $first = ShopProduct::where('active', true)->orderBy('position')->first();
        $first->update(['stock' => false]);
        $html = $this->get(route('shop', ['per' => 24, 'sort' => 'name']))->assertOk()->getContent();
        $names = ShopProduct::where('active', true)->where('stock', true)->pluck('name');
        $this->assertGreaterThan(max($names->map(fn ($n) => strrpos($html, e($n)))->all()), strpos($html, e($first->name)));
    }

    public function test_did_it_arrive_yes_marks_delivered_and_no_tells_corral(): void
    {
        $orders = ShopOrder::where('status', 'Shipped')->whereHas('customer', fn ($q) => $q->whereNotNull('email'))->get();
        $this->assertGreaterThanOrEqual(1, $orders->count());
        $o = $orders->first();
        $o->forceFill(['shipped_at' => now()->subDays(10), 'arrival_asked_at' => null, 'arrival_token' => null, 'arrival_answer' => null])->saveQuietly();
        Artisan::call('et:shop-arrival-checks');
        $o->refresh();
        $this->assertNotNull($o->arrival_token);
        $this->assertDatabaseHas('contact_logs', ['customer_id' => $o->customer_id, 'template' => 'Did your order arrive?']);
        $this->get(route('shop.arrived', [$o->arrival_token, 'yes']))->assertOk()->assertSee('enjoy your order');
        $this->assertSame('Delivered', $o->fresh()->status);

        $o2 = ShopOrder::where('status', 'Shipped')->whereKeyNot($o->id)->first() ?? tap(ShopOrder::whereKeyNot($o->id)->first())->update(['status' => 'Shipped']);
        $o2->forceFill(['arrival_token' => str_repeat('z', 32), 'arrival_asked_at' => now(), 'arrival_answer' => null, 'shipped_at' => now()->subDays(8)])->saveQuietly();
        $this->get(route('shop.arrived', [str_repeat('z', 32), 'no']))->assertOk()->assertSee('looking into');
        $this->assertSame('no', $o2->fresh()->arrival_answer);
        $this->assertTrue(AdminNotification::where('kind', 'shop_orders')->where('title', 'like', '%didn%arrive%')->exists());
    }

    public function test_open_shop_orders_are_at_the_bottom_of_the_account_page(): void
    {
        $o = ShopOrder::whereIn('status', ['Placed', 'Shipped'])->whereNotNull('customer_id')->firstOrFail();
        $html = $this->actingAs($this->user('csr@example.com'))->get(route('corral.customers.show', $o->customer))->assertOk()->getContent();
        $this->assertStringContainsString('open</span>', $html);
        $this->assertGreaterThan(strpos($html, 'id="logs"'), strpos($html, 'id="shop"'));
    }

    public function test_list_pages_shows_who_last_edited(): void
    {
        $admin = $this->user('admin@example.com');
        $p = Page::orderBy('id')->firstOrFail();
        $this->actingAs($admin);
        $p->update(['title' => 'Edited title '.uniqid()]);
        $this->assertSame($admin->id, (int) $p->fresh()->updated_by);
        $this->get(route('lando.pages.index', ['site' => $p->site_id]))->assertOk()->assertSee('Last Edited')->assertSee($admin->name);
    }

    public function test_was_this_fixed_text_and_a_no_answer_adds_a_call_back(): void
    {
        $c = $this->demo();
        $c->forceFill(['phone' => '5125550100', 'phone_type' => 'mobile'])->saveQuietly();
        $cb = Callback::create(['customer_id' => $c->id, 'phone' => $c->phone, 'call_at' => now(), 'reason' => 'Billing question', 'status' => 'open', 'via' => 'corral']);
        $csr = $this->user('csr@example.com');
        $this->actingAs($csr)->put(route('corral.callbacks.update', $cb), ['status' => 'done', 'outcome' => 'Explained the bill'])->assertSessionHas('status');
        $cb->refresh();
        $this->assertNotNull($cb->fixed_token);
        $this->assertDatabaseHas('contact_logs', ['customer_id' => $c->id, 'template' => 'Was this fixed?', 'channel' => 'SMS']);
        $before = Callback::where('customer_id', $c->id)->where('status', 'open')->count();
        $this->get(route('callback.fixed', [$cb->fixed_token, 'no']))->assertOk()->assertSee('call you back');
        $this->assertSame('no', $cb->fresh()->fixed_answer);
        $this->assertSame($before + 1, Callback::where('customer_id', $c->id)->where('status', 'open')->count());
        $this->assertTrue(AdminNotification::where('user_id', $csr->id)->where('title', 'like', 'Not fixed%')->exists());
        CallbackFixed::answer($cb->fresh(), 'yes');   // only the first answer counts
        $this->assertSame('no', $cb->fresh()->fixed_answer);
    }

    public function test_a_lead_locks_replies_and_unlocks_them(): void
    {
        $lead = User::where('active', true)->get()->first(fn ($u) => $u->isLead() && $u->hasPerm('ranger'));
        $this->assertNotNull($lead);
        $t = SupportTicket::whereIn('status', ['open', 'new'])->whereNull('locked_by')->firstOrFail();
        $this->actingAs($lead)->post(route('ranger.tickets.lock', $t))->assertSessionHas('status');
        $this->assertSame($lead->id, $t->fresh()->locked_by);
        $this->get(route('ranger.tickets.show', $t))->assertOk()->assertSee('Replies locked by '.$lead->name)->assertSee('Unlock Replies');
        $this->post(route('ranger.tickets.lock', $t))->assertSessionHas('status');
        $this->assertNull($t->fresh()->locked_by);
    }

    public function test_the_follow_up_lists_are_empty_when_nothing_is_due(): void
    {
        ShopOrder::query()->update(['unshipped_alerted_at' => now(), 'arrival_asked_at' => now()]);
        ShopCart::query()->update(['reminded_at' => now()]);
        $this->assertCount(0, ShopFollowUps::unshipped());
        $this->assertCount(0, ShopFollowUps::arrivalChecks());
        $this->assertCount(0, ShopFollowUps::cartsToRemind());
    }
}
