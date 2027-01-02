<?php

namespace App\Support;

use App\Models\AdminNotification;
use App\Models\ShopCart;
use App\Models\ShopOrder;
use App\Services\AccountActions;
use App\Services\Cart;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Shop follow-ups: one reminder email for a cart left on the account, a staff alert for orders that haven't
 * shipped, and a "Did your order arrive?" email after an order ships. Days and hours are in config/shop.php.
 */
class ShopFollowUps
{
    /** Carts left alone for config shop.cart_reminder_hours, not reminded yet, where the customer takes marketing email. */
    public static function cartsToRemind(): Collection
    {
        $pastDue = config('cms.campaigns.pause_past_due');

        return ShopCart::with('customer')->whereNull('reminded_at')->whereNull('filled_by')
            ->where('updated_at', '<=', now()->subHours((int) config('shop.cart_reminder_hours', 24)))
            ->whereHas('customer', fn ($q) => $q->whereNotNull('email')->where('marketing_opt_in', true)
                ->when($pastDue, fn ($q) => $q->where(fn ($w) => $w->where('balance', '<=', 0)->orWhereNull('due_date')->orWhereDate('due_date', '>=', today()))))
            ->get()->filter(fn ($cart) => ! empty($cart->items));
    }

    public static function remindCart(ShopCart $cart): string
    {
        $c = $cart->customer;
        $summary = Cart::summarize($cart->items, $c);
        $text = CustomerText::get($c, 'shop_cart_reminder', ['count' => $summary['count'], 'url' => route('shop.cart'),
            'items' => Str::limit($summary['lines']->pluck('name')->implode(', '), 120)]);
        $said = (new AccountActions($c, null, 'System'))->alert('Email', 'Shop cart reminder', $text);
        $cart->forceFill(['reminded_at' => now()])->saveQuietly();

        return $said;
    }

    /** Orders still Placed after config shop.unshipped_days, not alerted yet. */
    public static function unshipped(): Collection
    {
        return ShopOrder::with('customer')->where('status', 'Placed')->whereNull('unshipped_alerted_at')
            ->where('created_at', '<=', now()->subDays((int) config('shop.unshipped_days', 5)))->orderBy('id')->get();
    }

    public static function alertUnshipped(ShopOrder $o): void
    {
        AdminNotification::notify(AdminNotification::appUsers('corral'), 'shop_orders', 'Order '.$o->number.' hasn\'t shipped',
            'Placed '.$o->created_at->format('n/j/Y').' ('.(int) $o->created_at->diffInDays(now(), true).' days ago) for '.($o->customer?->name ?? 'a customer').'. Ship it or tell the customer why it\'s late.',
            route('corral.shop.orders.show', $o));
        $o->forceFill(['unshipped_alerted_at' => now()])->save();
    }

    /** Orders shipped config shop.arrival_check_days ago, not asked yet, on an account with an email. */
    public static function arrivalChecks(): Collection
    {
        return ShopOrder::with('customer')->where('status', 'Shipped')->whereNull('arrival_asked_at')->whereNotNull('shipped_at')
            ->where('shipped_at', '<=', now()->subDays((int) config('shop.arrival_check_days', 7)))
            ->whereHas('customer', fn ($q) => $q->whereNotNull('email'))->orderBy('id')->get();
    }

    public static function askArrival(ShopOrder $o): string
    {
        $token = Str::random(32);
        $o->forceFill(['arrival_token' => $token, 'arrival_asked_at' => now()])->save();
        $text = CustomerText::get($o->customer, 'shop_arrived', ['order' => $o->number,
            'yes' => route('shop.arrived', [$token, 'yes']), 'no' => route('shop.arrived', [$token, 'no'])]);

        return (new AccountActions($o->customer, null, 'System'))->alert('Email', 'Did your order arrive?', $text);
    }

    /** Yes marks it Delivered; No tells Corral. Only the first answer counts. */
    public static function arrived(ShopOrder $o, string $answer): void
    {
        if ($o->arrival_answer) {
            return;
        }
        $o->forceFill(['arrival_answer' => $answer, 'arrival_answered_at' => now()] + ($answer === 'yes' && $o->status === 'Shipped' ? ['status' => 'Delivered', 'delivered_at' => now()] : []))->save();
        $o->customer?->notes()->create(['author' => 'Customer (email)', 'category' => 'Shop', 'action' => 'Shop Order', 'priority' => $answer === 'no' ? 'High' : 'Low',
            'body' => 'Asked if shop order '.$o->number.' arrived: '.($answer === 'yes' ? 'Yes. Marked Delivered.' : 'No, it did not arrive.')]);
        if ($answer === 'no') {
            AdminNotification::notify(AdminNotification::appUsers('corral'), 'shop_orders', 'Order '.$o->number.' didn\'t arrive',
                ($o->customer?->name ?? 'The customer').' says the order shipped '.$o->shipped_at?->format('n/j/Y').' never came. Check with the carrier and contact them.', route('corral.shop.orders.show', $o));
        }
    }
}
