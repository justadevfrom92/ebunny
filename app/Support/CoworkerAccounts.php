<?php

namespace App\Support;

use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * A coworker's own customer account: the account number on their staff record (Sheriff → staff → "Their Own Customer
 * Account #"), or a customer with the same email as an active staff member. Opening one is logged with the coworker's name,
 * and Leads are told (once a day per person and account). Leads opening it aren't reported to each other.
 */
class CoworkerAccounts
{
    public static function owner(Customer $c): ?User
    {
        return User::where('active', true)->where(fn ($q) => $q->where('customer_account', $c->account)
            ->when($c->email, fn ($w) => $w->orWhereRaw('lower(email) = ?', [mb_strtolower($c->email)])))->first();
    }

    public static function flag(User $viewer, Customer $c, User $coworker): void
    {
        if ($viewer->isLead() || ! Cache::add('coworker-view.'.$viewer->id.'.'.$c->id.'.'.today()->toDateString(), 1, now()->endOfDay())) {
            return;
        }
        $leads = User::where('active', true)->get()->filter(fn ($u) => $u->isLead() && ! $u->is($coworker));
        $whose = $viewer->is($coworker) ? 'their own customer account' : $coworker->name.'\'s customer account';
        AdminNotification::notify($leads, 'coworker_account', $viewer->name.' opened '.$whose, 'Account '.$c->account.' at '.now('America/Chicago')->format('g:i A').'.', route('corral.coworker-views'));
    }
}
