<?php

namespace App\Support;

use App\Models\ContactLog;
use App\Models\Customer;

/**
 * How We Contact You (My Account → Profile): per topic in config myaccount.contact_topics, text, email or both.
 * No choice = the message goes the way it always has. Only routine messages (AccountActions::alert) follow it.
 */
class ContactPrefs
{
    public const CHOICES = ['' => 'Our usual way', 'text' => 'Text', 'email' => 'Email', 'both' => 'Text and email'];

    /** The topic key a message template belongs to, or null. */
    public static function topic(string $template): ?string
    {
        return self::match($template)[0] ?? null;
    }

    /** [topic key, the template start it matched] or null. */
    private static function match(string $template): ?array
    {
        foreach (config('myaccount.contact_topics') as $key => [, $templates]) {
            foreach ($templates as $t) {
                if (str_starts_with($template, $t)) {
                    return [$key, $t];
                }
            }
        }

        return null;
    }

    /** The customer's choice for a template's topic: text, email, both, or null. */
    public static function for(Customer $c, string $template): ?string
    {
        $topic = self::topic($template);

        return $topic ? (($c->contact_prefs ?? [])[$topic] ?? null) ?: null : null;
    }

    /** The channels a choice means for this customer (a text needs a mobile phone, an email an address). Empty = can't follow it. */
    public static function channels(Customer $c, string $choice): array
    {
        return array_values(array_filter([
            in_array($choice, ['text', 'both'], true) && CustomerReminders::textable($c) ? 'SMS' : null,
            in_array($choice, ['email', 'both'], true) && $c->email ? 'Email' : null,
        ]));
    }

    /** Already went out on that channel in the last few minutes (a caller that sends both kinds itself). */
    public static function justSent(Customer $c, string $template, string $channel): bool
    {
        $start = self::match($template)[1] ?? $template;   // "Weather notice" and "Weather notice: Heat" are the same message

        return ContactLog::where('customer_id', $c->id)->where('template', 'like', $start.'%')->where('channel', $channel)->where('created_at', '>=', now()->subMinutes(10))->exists();
    }
}
