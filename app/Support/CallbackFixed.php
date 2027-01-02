<?php

namespace App\Support;

use App\Models\AdminNotification;
use App\Models\Callback;
use App\Models\User;
use App\Services\AccountActions;
use Illuminate\Support\Str;

/**
 * "Was this fixed?" after a call back is marked Called: one routine text (inside the customer's text window)
 * with a Yes and a No link. No puts a new call back in the list and tells the person who made the call.
 */
class CallbackFixed
{
    /** Sends the text when the call back is on an account with a mobile number. Returns what happened, or null. */
    public static function ask(Callback $cb): ?string
    {
        $c = $cb->customer;
        if (! config('corral.callback_fixed_text', true) || ! $c || ! CustomerReminders::textable($c) || $cb->fixed_asked_at) {
            return null;
        }
        $token = Str::random(32);
        $cb->forceFill(['fixed_token' => $token, 'fixed_asked_at' => now()])->save();
        $text = CustomerText::get($c, 'callback_fixed', ['yes' => route('callback.fixed', [$token, 'yes']), 'no' => route('callback.fixed', [$token, 'no'])]);

        return (new AccountActions($c, null, 'System'))->alert('SMS', 'Was this fixed?', $text);
    }

    /** The customer tapped Yes or No. Only the first answer counts. */
    public static function answer(Callback $cb, string $answer): void
    {
        if ($cb->fixed_answer) {
            return;
        }
        $cb->forceFill(['fixed_answer' => $answer, 'fixed_answered_at' => now()])->save();
        $c = $cb->customer;
        $c?->notes()->create(['author' => 'Customer (text)', 'category' => 'Contact', 'action' => 'Was This Fixed', 'priority' => $answer === 'no' ? 'High' : 'Low',
            'body' => 'After call back #'.$cb->id.' ('.$cb->reason.') the customer answered: '.($answer === 'yes' ? 'Yes, it was fixed.' : 'No, it was not fixed. A new call back was added.')]);
        if ($answer === 'no') {
            $new = Callback::create(['customer_id' => $cb->customer_id, 'phone' => $cb->phone, 'call_at' => now(), 'reason' => $cb->reason,
                'details' => 'Not fixed: the customer answered No after call back #'.$cb->id.'.', 'status' => 'open', 'via' => 'Text answer']);
            $to = $cb->done_by ? User::whereKey($cb->done_by)->where('active', true)->get() : collect();
            AdminNotification::notify($to->isNotEmpty() ? $to : AdminNotification::appUsers('corral'), 'callback', 'Not fixed: call back #'.$cb->id,
                ($c?->name ?? 'Customer').' answered No to "Was this fixed?". New call back #'.$new->id.' is in the list.', route('corral.callbacks'));
        }
    }
}
