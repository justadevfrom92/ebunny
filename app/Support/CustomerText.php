<?php

namespace App\Support;

use App\Models\Customer;

/** Automatic messages to a customer in their language (lang/{en,es}/customer.php). */
class CustomerText
{
    /** customers.language holds English or Spanish (set at sign-up, in My Account → Profile, or by staff). */
    public static function lang(?Customer $c): string
    {
        return $c?->language === 'Spanish' ? 'es' : 'en';
    }

    /** The message $key for $c; :name is their first name unless given. */
    public static function get(Customer $c, string $key, array $params = []): string
    {
        $lang = self::lang($c);
        $params += ['name' => $c->first_name ?: trans('customer.there', [], $lang), 'brand' => config('brand.name')];

        return trim(preg_replace('/\s+([,.:])/', '$1', trans('customer.'.$key, $params, $lang)));
    }

    /** "in 3 days" / "tomorrow" in the customer's language. */
    public static function inDays(Customer $c, int $days): string
    {
        return $days === 1 ? trans('customer.tomorrow', [], self::lang($c)) : trans('customer.in_days', ['days' => $days], self::lang($c));
    }
}
