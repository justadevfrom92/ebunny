<?php

namespace Tests\Ci;

use App\Models\Customer;
use App\Models\ShopOrder;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Negative-negative: the wrong person → blocked, nothing changed */
#[Group('negative-negative')]
class ShopRoundBlockedTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_signed_out_people_reach_none_of_the_new_staff_pages(): void
    {
        $o = ShopOrder::firstOrFail();
        foreach ([route('corral.shop.sales'), route('corral.shop.bundles'), route('corral.shop.bundles.create'), route('corral.shop.orders.invoice', $o)] as $url) {
            $this->get($url)->assertRedirect();
        }
        $this->get(route('myaccount.order.invoice', $o))->assertRedirect();
    }

    public function test_a_customer_cannot_open_someone_elses_invoice(): void
    {
        $o = ShopOrder::whereNotNull('customer_id')->firstOrFail();
        $other = Customer::where('id', '!=', $o->customer_id)->where('account', '1219000000')->first() ?? Customer::where('id', '!=', $o->customer_id)->firstOrFail();
        $this->actingAs($other, 'customer')->get(route('myaccount.order.invoice', $o))->assertNotFound();
    }

    public function test_the_auditor_cannot_change_bundles_or_text_a_cart_link(): void
    {
        $auditor = $this->user('auditor@example.com');
        $c = Customer::orderBy('id')->firstOrFail();
        $this->actingAs($auditor)->post(route('corral.shop.bundles.store'), ['name' => 'X', 'skus' => ['TH-100', 'PR-500'], 'savings' => 1]);
        $this->assertDatabaseMissing('shop_bundles', ['name' => 'X']);
        $this->post(route('corral.customers.shop.cart-link', $c), ['qty' => ['TH-100' => 1]]);
        $this->assertDatabaseMissing('contact_logs', ['customer_id' => $c->id, 'template' => 'Shop cart link']);
    }

    public function test_staff_who_are_not_leads_cannot_lock_tickets(): void
    {
        $csr = $this->user('csr@example.com');
        $this->assertFalse($csr->isLead());
        $t = SupportTicket::whereNull('locked_by')->whereIn('status', ['open', 'new'])->firstOrFail();
        $this->actingAs($csr)->post(route('ranger.tickets.lock', $t))->assertForbidden();
        $this->assertNull($t->fresh()->locked_by);
    }

    public function test_a_rep_cannot_open_shop_sales_without_corral(): void
    {
        $noCorral = User::where('active', true)->get()->first(fn ($u) => ! $u->hasPerm('corral'));
        if (! $noCorral) {
            $this->markTestSkipped('Every sample user has Corral.');
        }
        $this->actingAs($noCorral)->get(route('corral.shop.sales'))->assertRedirect(route('admin.launcher', ['denied' => 'corral']));
    }

    public function test_signed_out_visitors_cannot_apply_a_promo_code(): void
    {
        $this->post(route('myaccount.checkout.promo'), ['promo' => 'SHOP10'])->assertRedirect();
        $this->assertNull(session('shop_promo'));
    }

    public function test_the_auditor_and_reps_without_caboose_cannot_save_promo_codes(): void
    {
        $this->actingAs($this->user('auditor@example.com'))->post(route('caboose.promos.save'), ['code' => 'AUD1', 'description' => 'x', 'applies_to' => 'shop', 'credit' => 5, 'active' => 1]);
        auth()->guard('web')->logout();
        $this->actingAs($this->user('csr@example.com'))->post(route('caboose.promos.save'), ['code' => 'CSR1', 'description' => 'x', 'applies_to' => 'shop', 'credit' => 5, 'active' => 1])->assertRedirect();
        $this->assertDatabaseMissing('promo_codes', ['code' => 'AUD1'])->assertDatabaseMissing('promo_codes', ['code' => 'CSR1']);
    }
}
