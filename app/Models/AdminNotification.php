<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Something an admin user should know about: a report or export finished, a new support ticket, a customer
 * writing back on a ticket, a new website email, a file added, a campaign sent. It adds to the number on
 * their avatar until they open it. Each person picks the kinds they want in Settings.
 */
class AdminNotification extends Model
{
    public const UPDATED_AT = null;

    /** kind => [label in Settings, who gets it, icon] */
    public const KINDS = [
        'ticket_new' => ['New support tickets', 'Ranger team: a customer opened a ticket', '🎫'],
        'ticket_late' => ['Tickets waiting too long', 'Ranger managers: a customer has waited longer than the set hours for a staff reply', '⏱'],
        'call_review' => ['Call reviews', 'A Lead scored one of your phone calls', '☎'],
        'callback' => ['Call backs', 'A call back was handed to you on your shift, or one you took (for Leads, one nobody took) is past its promised time', '📞'],
        'efl' => ['EFL price mismatches', 'A price printed on a plan\'s EFL doesn\'t match the live rates (Astro)', '🏷'],
        'signup_review' => ['Sign-ups to review', 'A new sign-up shares a card, phone or device with other recent sign-ups and is held', '🚩'],
        'missed_job' => ['Missed jobs', 'A scheduled job didn\'t run on time (Sheriff)', '⏰'],
        'api_spike' => ['Connection failures', 'An outside connection (API) is failing a lot right now (Sheriff)', '⚡'],
        'backup' => ['Backup check failed', 'The nightly database backup or its test restore failed (Sheriff)', '💾'],
        'watch' => ['Watched accounts', 'A payment, ticket, service order or status changed on an account you watch', '👁'],
        'mention' => ['Mentions', 'A coworker @mentioned you in an account note', '@'],
        'coworker_account' => ['Coworker accounts', 'Leads: someone opened a coworker\'s own customer account', '🔒'],
        'coaching' => ['Coaching follow-ups', 'Leads: a coaching follow-up you set is due', '🗒'],
        'time_off' => ['Time off', 'Your time off was approved or not; and Leads: a time off request waits for approval', '🏖'],
        'phones_busy' => ['Phones busy', 'Leads: everyone on shift is on a call', '📞'],
        'stuck_orders' => ['Stuck service orders', 'Leads: the weekly list of stuck switches and move-ins', '⏳'],
        'contract_letters' => ['Contract letters', 'Leads: contract letters that haven\'t been mailed', '✉'],
        'shift_swap' => ['Shift swaps', 'A coworker asked you to take a shift, or answered your ask; and Leads: a swap waits for approval', '🔁'],
        'dispute' => ['Late bill disputes', 'Leads: a bill dispute is still open past its deadline', '⚖'],
        'critical-care' => ['Critical care ended', 'Leads: a customer\'s critical care certification passed its end date', '🩺'],
        'ticket_reply' => ['Support ticket chats', 'Your tickets: the customer wrote back (My Account or email)', '💬'],
        'email' => ['Emails', 'New Web Messages from the website contact form', '✉'],
        'report' => ['Reports done', 'Your Walker reports finished running', '📊'],
        'file' => ['Files finished', 'Your exports are ready, and new files in Walker folders', '📁'],
        'campaign' => ['Campaigns finished', 'Rodeo campaigns finished sending', '📣'],
        'approval' => ['Lead approvals', 'Leads: someone asked for approval on a Friends & Family account; and you: your request was approved or denied', '✅'],
        'security' => ['Security', 'Your account signed in from a new browser or IP address; and Sheriff: someone reported a sign-in they don\'t recognize', '🔒'],
        'payment-plan' => ['Missed plan payments', 'A payment arrangement or deferred payment plan you set up missed an installment; and Leads: every missed one', '📅'],
        'follow-up' => ['Overdue follow-ups', 'Your CRM follow-ups that are past due; and Leads: the team\'s overdue follow-ups', '⏰'],
        'shared-login' => ['Shared sign-ins', 'Sheriff: someone\'s account is signed in from two places at once', '👥'],
        'unused-staff' => ['Unused staff accounts', 'Sheriff: staff accounts nobody has signed in to for a while', '💤'],
        'export' => ['Scheduled exports', 'A scheduled export you set up was emailed, or couldn\'t be', '📤'],
        'refund' => ['Refunds to approve', 'Someone asked for a refund (you have the Refunds right)', '💵'],
        'queue' => ['Queue items for you', 'Someone assigned you an item in a Corral exception queue', '📥'],
        'health' => ['System health', 'Sheriff: a heartbeat check goes bad, and when it\'s healthy again', '❤'],
        'bad_rating' => ['Bad ticket ratings', 'Leads: a customer rated a support ticket bad; follow up with them', '👎'],
        'lead_digest' => ['Lead morning digest', 'Leads: one email each weekday morning with what\'s waiting on Leads', '🌅'],
        'promo_ending' => ['Promo codes ending', 'A promo code ends in 7 days (Caboose)', '🏷'],
        'policy' => ['Policy updates', 'A policy change was posted for you to read', '📜'],
        'shop_orders' => ['Shop order problems', 'Corral: a Shop order hasn\'t shipped in 5 days, or a customer says it never arrived', '📦'],
        'on_call' => ['On-call alerts', 'You\'re on call and a system alert came in after hours (Sheriff)', '📟'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** Links are kept as paths ("/admin/ranger/tickets/12"), so they work on any host the admin runs on. */
    protected function setUrlAttribute(?string $url): void
    {
        $this->attributes['url'] = $url === null ? null : (parse_url($url, PHP_URL_PATH) ?: '/').(($q = parse_url($url, PHP_URL_QUERY)) ? '?'.$q : '');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Send to each person who wants this kind (on unless they turned it off in Settings). */
    public static function notify(iterable|User $users, string $kind, string $title, ?string $body = null, ?string $url = null): int
    {
        $n = 0;
        foreach ($users instanceof User ? [$users] : $users as $u) {
            if ($u && $u->active && $u->wantsNotification($kind)) {
                // In their quiet hours, it arrives when the quiet hours end (urgent kinds come through right away)
                $at = in_array($kind, config('admin.urgent_notifications'), true) ? null : $u->quietUntil();
                self::create(['user_id' => $u->id, 'kind' => $kind, 'title' => mb_substr($title, 0, 200), 'body' => $body ? mb_substr($body, 0, 500) : null, 'url' => $url, 'created_at' => $at ?? now()]);
                $n++;
            }
        }

        return $n;
    }

    /** Everyone whose role (or own rights) opens an app. */
    public static function appUsers(string $perm): Collection
    {
        return User::where('active', true)->with('role')->get()->filter(fn ($u) => $u->hasPerm($perm));
    }

    public function icon(): string
    {
        return self::KINDS[$this->kind][2] ?? '🔔';
    }
}
