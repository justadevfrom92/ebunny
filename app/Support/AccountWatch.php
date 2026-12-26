<?php

namespace App\Support;

use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Watched accounts (☆ Watch on the Corral account page): the people watching an account get a notification when a
 * payment goes through or fails, a ticket is opened or the customer replies, the service order changes, or the status changes.
 * Whoever made the change isn't told about their own change.
 */
class AccountWatch
{
    public static function watching(User $u, Customer $c): bool
    {
        return DB::table('account_watches')->where('user_id', $u->id)->where('customer_id', $c->id)->exists();
    }

    public static function toggle(User $u, Customer $c): bool
    {
        if (self::watching($u, $c)) {
            DB::table('account_watches')->where('user_id', $u->id)->where('customer_id', $c->id)->delete();

            return false;
        }
        DB::table('account_watches')->insert(['user_id' => $u->id, 'customer_id' => $c->id, 'created_at' => now()]);

        return true;
    }

    public static function tell(?int $customerId, string $title, string $body): void
    {
        if (! $customerId) {
            return;
        }
        $ids = DB::table('account_watches')->where('customer_id', $customerId)->pluck('user_id');
        if ($ids->isEmpty()) {
            return;
        }
        $c = Customer::find($customerId);
        $users = User::whereIn('id', $ids)->where('active', true)->get()->reject(fn ($u) => $u->id === auth()->id());
        if ($c && $users->isNotEmpty()) {
            AdminNotification::notify($users, 'watch', $c->account.' '.$c->name.': '.$title, $body, route('corral.customers.show', $c));
        }
    }
}
