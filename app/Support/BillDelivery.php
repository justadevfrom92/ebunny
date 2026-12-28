<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\ContactLog;
use App\Models\User;
use App\Services\AccountActions;
use Illuminate\Database\Eloquent\Builder;

/** Did the "Bill Ready" email for a bill get there (sent, opened, clicked, bounced)? And resending it. */
class BillDelivery
{
    public const TEMPLATE = 'Bill Ready';

    public const STAGES = ['dropped' => ['Bounced', 'bad'], 'suppressed' => ['Blocked', 'bad'], 'clicked' => ['Clicked', 'ok'], 'opened' => ['Opened', 'ok'],
        'sent' => ['Sent', ''], 'queued' => ['Queued', 'warn'], 'not sent' => ['Not sent', 'warn'], 'held' => ['Held', 'warn']];

    /** The newest Bill Ready email for the bill */
    public static function email(Bill $b): ?ContactLog
    {
        return ContactLog::where('bill_id', $b->id)->where('channel', 'Email')->where('template', self::TEMPLATE)->latest('id')->first();
    }

    /** [label, tone, email or null, how many times sent] */
    public static function status(Bill $b, ?ContactLog $e = null): array
    {
        if ($b->held_at) {
            return ['Held for checking', 'warn', null];
        }
        $e ??= self::email($b);
        if (! $e) {
            return $b->customer?->paperless ? ['No email', 'warn', null] : ['Mailed', '', null];
        }
        [$label, $tone] = self::STAGES[$e->stage()] ?? [ucfirst($e->stage()), ''];

        return [$label, $tone, $e];
    }

    /** Send the bill's Bill Ready email again (through the same email service as every other email) */
    public static function resend(Bill $b, User $by): string
    {
        if ($b->held_at) {
            return 'Bill '.($b->invoice ?: $b->reference).' is held in Caboose → Bill Check; release the bill run first.';
        }
        $c = $b->customer;
        $said = (new AccountActions($c, $by))->alert('Email', self::TEMPLATE, 'Your bill '.($b->invoice ?: $b->reference).' dated '.$b->billed_on->format('M j, Y').' for $'.number_format((float) $b->amount, 2).' is ready in My Account.');
        ContactLog::where('customer_id', $c->id)->where('template', self::TEMPLATE)->whereNull('bill_id')->where('created_at', '>=', now()->subMinute())->update(['bill_id' => $b->id, 'to_address' => $c->email]);
        $c->notes()->create(['user_id' => $by->id, 'author' => $by->name, 'category' => 'Billing', 'action' => 'Resend Bill', 'priority' => 'Normal',
            'body' => 'Bill '.($b->invoice ?: $b->reference).' email sent again to '.($c->email ?: 'no email on file').'. '.$said]);

        return 'Bill '.($b->invoice ?: $b->reference).' resent to '.($c->email ?: 'no email on file').'. '.$said;
    }

    /** Bill Ready emails that bounced or were blocked in the last $days days, with nothing sent for that bill since */
    public static function bounced(int $days = 60): Builder
    {
        return ContactLog::query()->from('contact_logs as cl')->select('cl.*')
            ->whereNotNull('cl.bill_id')->where('cl.channel', 'Email')->where('cl.template', self::TEMPLATE)
            ->where(fn ($q) => $q->whereNotNull('cl.dropped_at')->orWhere('cl.status', 'suppressed'))
            ->where('cl.created_at', '>=', now()->subDays($days))
            ->whereNotExists(fn ($q) => $q->from('contact_logs as n')->whereColumn('n.bill_id', 'cl.bill_id')->where('n.template', self::TEMPLATE)->whereColumn('n.id', '>', 'cl.id'));
    }
}
