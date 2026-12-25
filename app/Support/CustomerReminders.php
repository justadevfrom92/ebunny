<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ServiceAddress;
use App\Services\AccountActions;
use Illuminate\Support\Carbon;

/** Automatic customer messages: payment receipts, move date reminders, expiring AutoPay cards. In the customer's language. */
class CustomerReminders
{
    /** A text can go to this customer (has a phone that isn't a landline). */
    public static function textable(Customer $c): bool
    {
        return (bool) $c->phone && $c->phone_type !== 'landline';
    }

    /** Successful payments from the last 2 days with no receipt yet. */
    public static function receiptsDue()
    {
        return Payment::with('customer')->where('status', 'Success')->whereNull('receipt_sent_at')->whereNull('reversed_at')
            ->where('created_at', '>=', now()->subDays(2))->orderBy('id');
    }

    public static function receipt(Payment $p): string
    {
        $c = $p->customer;
        $text = CustomerText::get($c, 'payment_receipt', ['amount' => number_format((float) $p->amount, 2), 'date' => $p->paid_on->format('n/j/Y'), 'account' => $c->account]);
        if (self::textable($c)) {
            (new AccountActions($c, null, 'System'))->alert('SMS', 'Payment receipt', $text);   // routine: inside their text window
        }
        $p->forceFill(['receipt_sent_at' => now()])->saveQuietly();

        return $text;
    }

    /** Service starting or ending within the next N days (config corral.reminders.move_days) and not reminded yet. */
    public static function movesDue(): array
    {
        $until = today()->addDays((int) config('corral.reminders.move_days'))->toDateString();
        $from = today()->addDay()->toDateString();

        return [
            'start' => ServiceAddress::with('customer')->whereNull('start_reminded_at')->whereDate('service_start', '>=', $from)->whereDate('service_start', '<=', $until)->get(),
            'end' => ServiceAddress::with('customer')->whereNull('end_reminded_at')->whereDate('service_end', '>=', $from)->whereDate('service_end', '<=', $until)->get(),
        ];
    }

    public static function move(ServiceAddress $a, string $which): string
    {
        $c = $a->customer;
        $date = $which === 'start' ? $a->service_start : $a->service_end;
        $text = CustomerText::get($c, $which === 'start' ? 'move_start_soon' : 'move_end_soon', ['address' => $a->street.', '.$a->city,
            'date' => $date->format('n/j/Y'), 'days' => CustomerText::inDays($c, (int) today()->diffInDays($date)), 'phone' => config('brand.phone')]);
        $actions = new AccountActions($c, null, 'System');
        $template = $which === 'start' ? 'Move-in reminder' : 'Move-out reminder';
        if ($c->email) {
            $actions->alert('Email', $template, $text);
        }
        if (self::textable($c)) {
            $actions->alert('SMS', $template, $text);
        }
        $a->forceFill([$which === 'start' ? 'start_reminded_at' : 'end_reminded_at' => now()])->save();
        $c->notes()->create(['author' => 'System', 'category' => 'Contact', 'action' => $template, 'priority' => 'Low', 'body' => $template.' sent: service at '.$a->street.' '.($which === 'start' ? 'starts' : 'ends').' '.$date->format('n/j/Y').'.']);

        return $text;
    }

    /** The last day a card works: the end of its expiry month (expires is MM/YYYY). */
    public static function lastDay(?string $expires): ?Carbon
    {
        return preg_match('#^(\d{1,2})/(\d{2}|\d{4})$#', (string) $expires, $m)
            ? Carbon::create(strlen($m[2]) === 2 ? 2000 + (int) $m[2] : (int) $m[2], (int) $m[1], 1)->endOfMonth()->startOfDay()
            : null;
    }

    /** AutoPay cards that stop working within N days (config corral.reminders.card_days), once per expiry date. */
    public static function cardsDue()
    {
        $days = (int) config('corral.reminders.card_days');

        return PaymentMethod::with('customer')->where('autopay', true)->where('type', 'Credit Card')->whereNull('removed_at')->get()
            ->filter(function ($m) use ($days) {
                $last = self::lastDay($m->expires);

                return $last && $last->gte(today()) && $last->lte(today()->addDays($days)) && $m->expiry_notice_for !== $m->expires;
            })->values();
    }

    public static function card(PaymentMethod $m): string
    {
        $c = $m->customer;
        $text = CustomerText::get($c, 'card_expiring', ['last4' => $m->last4, 'expires' => $m->expires, 'url' => route('myaccount.methods')]);
        $actions = new AccountActions($c, null, 'System');
        if ($c->email) {
            $actions->alert('Email', 'AutoPay card expiring', $text);
        }
        if (self::textable($c)) {
            $actions->alert('SMS', 'AutoPay card expiring', $text);
        }
        $m->forceFill(['expiry_notice_for' => $m->expires])->save();
        $c->notes()->create(['author' => 'System', 'category' => 'Billing', 'action' => 'Card Expiring', 'priority' => 'Low', 'body' => 'AutoPay card ending '.$m->last4.' expires '.$m->expires.'; reminder sent.']);

        return $text;
    }
}
