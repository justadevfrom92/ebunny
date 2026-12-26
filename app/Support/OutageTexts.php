<?php

namespace App\Support;

use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\SiteNotice;
use App\Services\AccountActions;

/**
 * Outage Banner texts: when an outage banner is turned on with "Text customers in these ZIPs", customers with service on
 * in those ZIPs who can get texts get one right away (an urgent text, any hour). When it's turned off, the same customers get an all-clear.
 */
class OutageTexts
{
    /** Customers with service on in the outage's ZIPs who can get texts */
    public static function recipients(SiteNotice $n)
    {
        return Customer::whereIn('status', config('corral.weather_statuses'))->whereNull('merged_into_id')->get()
            ->filter(fn ($c) => $c->zip && $n->covers((string) $c->zip) && CustomerReminders::textable($c))->values();
    }

    public static function send(SiteNotice $n): int
    {
        $count = 0;
        foreach (self::recipients($n) as $c) {
            $body = CustomerText::get($c, 'outage_text', ['title' => rtrim($n->title, '.'), 'message' => $n->message, 'url' => url('/outages')]);
            (new AccountActions($c, null, 'System'))->urgentText('Outage alert', $body, 'outage');
            self::tag($c, 'Outage alert', $n);
            $count++;
        }
        $n->forceFill(['texted_count' => $count])->save();

        return $count;
    }

    /** The all-clear, to everyone who got this outage's text (once) */
    public static function allClear(SiteNotice $n): int
    {
        if ($n->all_clear_at || ! $n->text_customers) {
            return 0;
        }
        $count = 0;
        $ids = ContactLog::where('site_notice_id', $n->id)->where('template', 'Outage alert')->distinct()->pluck('customer_id');
        foreach (Customer::whereIn('id', $ids)->with('market')->get() as $c) {
            $body = CustomerText::get($c, 'outage_all_clear', ['title' => rtrim($n->title, '.'), 'utility' => $c->market?->short ?? 'your utility']);
            (new AccountActions($c, null, 'System'))->urgentText('Outage all-clear', $body, 'outage');
            self::tag($c, 'Outage all-clear', $n);
            $count++;
        }
        $n->forceFill(['all_clear_at' => now(), 'all_clear_count' => $count])->save();

        return $count;
    }

    private static function tag(Customer $c, string $template, SiteNotice $n): void
    {
        ContactLog::where('customer_id', $c->id)->where('template', $template)->whereNull('site_notice_id')->latest('id')->limit(1)->update(['site_notice_id' => $n->id]);
    }
}
