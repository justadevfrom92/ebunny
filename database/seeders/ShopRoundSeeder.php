<?php

namespace Database\Seeders;

use App\Models\Callback;
use App\Models\Customer;
use App\Models\Page;
use App\Models\PromoCode;
use App\Models\ShopBundle;
use App\Models\ShopCart;
use App\Models\ShopOrder;
use App\Models\ShopProduct;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Sample data (all made up) for: Shop bundles, a per-account limit, ship and delivery dates (one order late to
 * ship, one asked "did it arrive?"), carts kept on accounts (one with saved-for-later, one filled by staff),
 * who last edited website pages, a "was this fixed?" answer, and a ticket a Lead locked.
 */
class ShopRoundSeeder extends Seeder
{
    public function run(): void
    {
        // Shop promo codes (fictional), entered on the Shop checkout page
        PromoCode::updateOrCreate(['code' => 'SHOP10'], ['description' => '10% off Shop items', 'applies_to' => 'shop', 'percent_off' => 10, 'credit' => 0, 'active' => true, 'ends_on' => today()->addMonths(2)]);
        PromoCode::updateOrCreate(['code' => 'GADGET15'], ['description' => '$15 off a first Shop order', 'applies_to' => 'shop', 'credit' => 15, 'active' => true, 'new_customers_only' => true, 'max_uses' => 500]);
        PromoCode::updateOrCreate(['code' => 'SUMMERSHOP'], ['description' => 'Summer Shop sale (ended)', 'applies_to' => 'shop', 'percent_off' => 20, 'credit' => 0, 'active' => true, 'starts_on' => today()->subMonths(6), 'ends_on' => today()->subMonths(3)]);

        $sku = fn (string $cat, int $n = 0) => ShopProduct::where('cat', $cat)->where('active', true)->where('stock', true)->orderBy('position')->skip($n)->value('sku');
        $thermo = $sku('thermostats');
        $ev = $sku('ev');
        $bundles = array_filter([
            $thermo && ShopProduct::where('sku', 'PR-500')->exists() ? ['name' => 'Thermostat + Surge Protection', 'skus' => [$thermo, 'PR-500'], 'savings' => 25] : null,
            $ev && $sku('ev', 1) ? ['name' => 'EV Charger + Install', 'skus' => [$ev, $sku('ev', 1)], 'savings' => 75] : null,
            $sku('lighting') && $sku('plugs') ? ['name' => 'Bulbs + Smart Plug Starter', 'skus' => [$sku('lighting'), $sku('plugs')], 'savings' => 5, 'active' => false] : null,
        ]);
        foreach ($bundles as $b) {
            ShopBundle::create($b + ['active' => true]);
        }
        if ($thermo) {
            ShopProduct::where('sku', $thermo)->update(['limit_per_account' => 2]);
        }

        // Ship and delivery dates on the sample orders; one placed order is late to ship, one shipped order was asked if it arrived
        foreach (ShopOrder::orderBy('id')->get() as $i => $o) {
            $at = $o->created_at;
            match ($o->status) {
                'Shipped' => $o->forceFill(['shipped_at' => $at->copy()->addDays(2)])->saveQuietly(),
                'Delivered' => $o->forceFill(['shipped_at' => $at->copy()->addDays(1), 'delivered_at' => $at->copy()->addDays(4)])->saveQuietly(),
                default => null,
            };
        }
        if ($late = ShopOrder::where('status', 'Placed')->orderBy('id')->first()) {
            $late->forceFill(['created_at' => now()->subDays(6)])->saveQuietly();
        }
        if ($asked = ShopOrder::where('status', 'Shipped')->orderBy('id')->first()) {
            $asked->forceFill(['shipped_at' => now()->subDays(9), 'arrival_token' => str_repeat('a', 32), 'arrival_asked_at' => now()->subDays(2)])->saveQuietly();
        }

        // Carts kept on accounts: the first sample customer left two items and saved one for later; another had a cart filled by staff
        $customers = Customer::orderBy('id')->limit(3)->get();
        $staff = User::where('active', true)->orderBy('id')->first();
        if ($c = $customers->get(0)) {
            ShopCart::create(['customer_id' => $c->id, 'items' => array_filter([$sku('lighting') => 2, $sku('plugs') => 1]), 'saved' => array_values(array_filter([$sku('solar')])),
                'reminded_at' => now()->subHours(3), 'created_at' => now()->subDays(2), 'updated_at' => now()->subDay()]);
        }
        if (($c = $customers->get(2)) && $thermo) {
            ShopCart::create(['customer_id' => $c->id, 'items' => [$thermo => 1, 'PR-500' => 1], 'filled_by' => $staff?->id]);
        }

        // Who last edited website pages
        $editors = User::where('active', true)->orderBy('id')->limit(3)->pluck('id');
        foreach (Page::orderBy('id')->limit(12)->get() as $i => $p) {
            Page::whereKey($p->id)->update(['updated_by' => $editors[$i % max(1, $editors->count())] ?? null]);
        }

        // A "was this fixed?" answer on the done call back
        Callback::where('status', 'done')->orderBy('id')->limit(1)->get()->each(fn ($cb) => $cb->forceFill(['fixed_token' => str_repeat('b', 32),
            'fixed_asked_at' => $cb->done_at ?? now()->subDay(), 'fixed_answer' => 'yes', 'fixed_answered_at' => ($cb->done_at ?? now()->subDay())->copy()->addHour()])->save());

        // A ticket a Lead locked
        $lead = User::where('active', true)->get()->first(fn ($u) => $u->isLead());
        if ($lead && ($t = SupportTicket::whereIn('status', ['open', 'new'])->whereNotNull('customer_id')->orderBy('id')->skip(2)->first())) {
            $t->forceFill(['locked_by' => $lead->id, 'locked_at' => now()->subHours(5)])->save();
        }
    }
}
