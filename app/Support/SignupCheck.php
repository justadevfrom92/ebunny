<?php

namespace App\Support;

use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\CustomerFlag;
use App\Models\PaymentMethod;
use App\Models\SignupReview;
use App\Models\User;

/**
 * Suspicious sign-ups: a new order that shares a card (type, last 4 and expiry), a phone number or a device (IP address)
 * with at least config corral.signup_check.min_others other sign-ups in the last days is held for review before its
 * order goes to the utility. Leads with Corral are told. Sending orders isn't connected yet; it must skip held ones.
 */
class SignupCheck
{
    public static function check(Customer $c): ?SignupReview
    {
        $cfg = config('corral.signup_check');
        if (! $cfg['enabled'] || SignupReview::where('customer_id', $c->id)->exists()) {
            return null;
        }
        $since = now()->subDays((int) $cfg['days']);
        $recent = fn () => Customer::where('id', '!=', $c->id)->where('created_at', '>=', $since);
        $reasons = [];
        $digits = preg_replace('/\D/', '', (string) $c->phone);
        if (strlen($digits) >= 10) {
            $same = $recent()->whereNotNull('phone')->get(['id', 'account', 'phone'])->filter(fn ($o) => substr(preg_replace('/\D/', '', $o->phone), -10) === substr($digits, -10));
            $same->count() >= $cfg['min_others'] && $reasons[] = 'Same phone as '.$same->pluck('account')->implode(', ');
        }
        if ($c->ip) {
            $same = $recent()->where('ip', $c->ip)->pluck('account');
            $same->count() >= $cfg['min_others'] && $reasons[] = 'Same device (IP '.$c->ip.') as '.$same->implode(', ');
        }
        foreach (PaymentMethod::where('customer_id', $c->id)->whereNull('removed_at')->whereNotNull('last4')->get() as $m) {
            $same = PaymentMethod::where('customer_id', '!=', $c->id)->where('type', $m->type)->where('last4', $m->last4)->where('expires', $m->expires)
                ->whereIn('customer_id', $recent()->select('id'))->with('customer:id,account')->get()->pluck('customer.account')->unique();
            $same->count() >= $cfg['min_others'] && $reasons[] = 'Same '.strtolower($m->type).' (ending '.$m->last4.') as '.$same->implode(', ');
        }
        if (! $reasons) {
            return null;
        }
        $r = SignupReview::create(['customer_id' => $c->id, 'reasons' => $reasons]);
        CustomerFlag::create(['customer_id' => $c->id, 'flag' => 'Multiple Enrollments', 'author' => 'System']);
        $c->notes()->create(['author' => 'System', 'category' => 'Enrollment', 'priority' => 'High', 'body' => 'Held for sign-up review before sending to the utility: '.implode('; ', $reasons).'.']);
        AdminNotification::notify(User::where('active', true)->get()->filter(fn ($u) => $u->isLead() && $u->hasPerm('corral')), 'signup_review',
            'Sign-up '.$c->account.' is held for review', implode('; ', $reasons), route('corral.signup-reviews'));

        return $r;
    }
}
