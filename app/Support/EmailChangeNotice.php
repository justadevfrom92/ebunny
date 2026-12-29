<?php

namespace App\Support;

use App\Models\ContactLog;
use App\Models\Customer;
use Illuminate\Support\Facades\Mail;

/** When an account's email changes, the old address gets a heads-up (no link, just who to call if it wasn't them) */
class EmailChangeNotice
{
    public static function send(Customer $c, string $old): void
    {
        $body = CustomerText::get($c, 'email_changed', ['new' => self::mask((string) $c->email), 'phone' => config('brand.phone')]);
        Mail::raw($body, fn ($m) => $m->to($old)->subject(config('brand.name').': your email address was changed'));
        ContactLog::create(['customer_id' => $c->id, 'channel' => 'Email', 'template' => 'Email change notice', 'body' => $body, 'status' => 'Sent',
            'to_address' => $old, 'sent_at' => now(), 'direction' => 'outbound']);
    }

    /** j***@example.com */
    public static function mask(string $email): string
    {
        [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($user, 0, 1).'***@'.$domain;
    }
}
