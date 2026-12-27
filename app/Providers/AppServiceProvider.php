<?php

namespace App\Providers;

use App\Models\Bill;
use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\ErcotTransaction;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Support\AccountWatch;
use App\Support\FirstBill;
use App\Support\SignupCheck;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->watchedAccounts();

        // Only admin users hold rights; a customer signed in to My Account never does.
        // Extra rights from config/admin.php (refunds) become gates: Gate::authorize('refunds')
        foreach (array_keys(config('admin.permissions')) as $perm) {
            Gate::define($perm, fn ($user) => $user instanceof User && $user->hasPerm($perm));
        }

        // Deleting is open to anyone who can open the app; changing API settings to anyone with Sheriff
        Gate::define('delete', fn ($user) => $user instanceof User && $user->active);
        Gate::define('configure', fn ($user) => $user instanceof User && $user->hasPerm('sheriff'));

        // Creating, editing and deleting admin apps from the launcher
        Gate::define('manage-apps', fn ($user) => $user instanceof User && $user->hasPerm('sheriff'));
    }

    /** Watched accounts: tell the watchers about payments, tickets, service order steps and status changes (App\Support\AccountWatch) */
    private function watchedAccounts(): void
    {
        // The first bill on an account: explain it to the customer (App\Support\FirstBill)
        Bill::created(fn ($b) => FirstBill::explain($b));
        // An email that bounced (dropped or suppressed): My Account asks the customer for a new address
        ContactLog::saved(function ($l) {
            if ($l->channel === 'Email' && $l->customer_id && ($l->dropped_at || $l->status === 'suppressed') && ($l->wasRecentlyCreated || $l->wasChanged(['dropped_at', 'status']))) {
                $c = Customer::find($l->customer_id);
                $c && ! $c->email_bounced_at && $c->forceFill(['email_bounced_at' => now()])->save();
            }
        });
        // A card added to a sign-up still waiting to go to the utility: check it against other recent sign-ups
        PaymentMethod::created(function ($m) {
            $c = $m->customer;
            if ($c && ($c->status === 'Submitted' || str_starts_with((string) $c->status, 'Pending'))) {
                SignupCheck::check($c);
            }
        });
        $money = fn ($v) => '$'.number_format((float) $v, 2);
        Payment::saved(function ($p) use ($money) {
            if ($p->wasRecentlyCreated || $p->wasChanged('status')) {
                AccountWatch::tell($p->customer_id, 'payment '.strtolower((string) $p->status), $money($p->amount).' '.($p->source ? 'by '.$p->source : '').' on '.$p->paid_on?->format('n/j/Y'));
            }
        });
        SupportTicket::created(fn ($t) => AccountWatch::tell($t->customer_id, 'ticket #'.$t->id.' opened', (string) $t->subject));
        SupportTicketMessage::created(function ($m) {
            if ($m->author === 'customer') {
                AccountWatch::tell($m->ticket?->customer_id, 'customer replied on ticket #'.$m->support_ticket_id, Str::limit($m->body, 120));
            }
        });
        ErcotTransaction::created(fn ($t) => AccountWatch::tell($t->customer_id, 'service order update', $t->label.' ('.$t->trans_type.') on '.$t->trans_date?->format('n/j/Y')));
        Customer::updated(function ($c) {
            if ($c->wasChanged('status')) {
                AccountWatch::tell($c->id, 'status changed', $c->getOriginal('status').' → '.$c->status);
            }
        });
    }
}
