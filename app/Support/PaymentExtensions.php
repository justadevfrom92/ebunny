<?php

namespace App\Support;

use App\Models\BillDispute;
use App\Models\Customer;
use App\Models\Holiday;
use App\Models\PaymentExtension;
use App\Models\PaymentPlan;
use App\Models\User;
use Illuminate\Support\Carbon;

/** One-time due date push for a bill (config billing.extension). */
class PaymentExtensions
{
    /** The unpaid bill it would move: the oldest unpaid one with a due date */
    public static function bill(Customer $c)
    {
        return $c->bills()->whereNull('paid_on')->whereNotNull('due_on')->orderBy('due_on')->first();
    }

    /** Why it can't be given now, or null */
    public static function whyNot(Customer $c): ?string
    {
        $cfg = config('billing.extension');
        $b = self::bill($c);
        if ((float) $c->balance <= 0 || ! $b) {
            return 'There\'s no bill to pay right now.';
        }
        if ($last = PaymentExtension::where('customer_id', $c->id)->where('created_at', '>=', now()->subDays($cfg['once_per_days']))->latest('id')->first()) {
            return 'You already had more time on '.$last->created_at->format('F j, Y').'. You can ask again after '.$last->created_at->copy()->addDays($cfg['once_per_days'])->format('F j, Y').'.';
        }
        if (PaymentPlan::where('customer_id', $c->id)->where('status', 'active')->exists()) {
            return 'Your bill is on a payment arrangement.';
        }
        if (BillDispute::where('customer_id', $c->id)->where('status', 'open')->exists()) {
            return 'We\'re looking into a question on your bill; reminders are on hold until it\'s settled.';
        }
        $days = (int) today()->diffInDays($b->due_on, false);
        if ($days > $cfg['before_days']) {
            return 'You can ask for more time starting '.$b->due_on->copy()->subDays($cfg['before_days'])->format('F j').'.';
        }
        if (-$days > $cfg['after_days']) {
            return 'Your bill is more than '.$cfg['after_days'].' days past due. Call us at '.config('brand.phone').' to talk about options.';
        }

        return null;
    }

    public static function newDue(Customer $c): Carbon
    {
        return Holiday::nextBusinessDay(max(self::bill($c)->due_on->copy(), today())->addDays(config('billing.extension.days')));
    }

    public static function give(Customer $c, string $source, ?User $by = null): PaymentExtension
    {
        $b = self::bill($c);
        $to = self::newDue($c);
        $ext = PaymentExtension::create(['customer_id' => $c->id, 'bill_id' => $b->id, 'from_date' => $b->due_on, 'to_date' => $to, 'source' => $source, 'user_id' => $by?->id]);
        $b->update(['due_on' => $to]);
        $c->update(['due_date' => $to]);
        $c->notes()->create(['user_id' => $by?->id, 'author' => $by?->name ?? 'Customer (MyAccount)', 'category' => 'Payment', 'action' => 'PA/DPP/Extension Inquiry',
            'body' => 'Payment extension: bill '.$b->reference.' now due '.$to->format('n/j/Y').' (was '.$ext->from_date->format('n/j/Y').'), from '.$source.'.']);

        return $ext;
    }
}
