<?php

namespace Database\Seeders;

use App\Models\GuideArticle;
use App\Models\NoteTemplate;
use App\Models\Phonecall;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Sample data (all fictional): Staff Guide how-tos written by sample staff, whose steps follow the real menus and
 * buttons; a few saved notes; call reasons on recent calls; a solved ticket waiting for its rating text and an
 * open one that's waited too long for a reply.
 */
class StaffDeskSeeder extends Seeder
{
    public function run(): void
    {
        $by = fn (string $email) => User::where('email', $email)->value('id');
        $morgan = $by('morgan.placeholder@staff.example.com');
        $jordan = $by('jordan.sampleton@staff.example.com');
        $riley = $by('riley.testwood@staff.example.com');
        $finance = $by('finance@example.com');
        $lead = $by('lead@example.com');

        foreach ([
            [$morgan, 'Log a phone call with a customer', 'Calls & Tickets', 'After every call that isn\'t already logged by the phone system, so the account shows what was talked about and why they called.', [
                'Open the account (Corral → Customer Search, type their name, phone, email or account #, then Search and click the account).',
                'Scroll to the Phone Calls panel and click New Contact. The Account box is filled in for you. (You can also start from Corral → Phone Calls → New Contact and type the account number.)',
                'Leave Kind on Phone Call.',
                'Under Direction pick From the customer if they called us, or To the customer if we called them.',
                'Pick the Call Reason. It\'s required for phone calls; use Other only if nothing fits.',
                'Type how many Minutes the call took.',
                'In What happened, write what they asked and what you did, in plain words.',
                'Pick the Resolution: Resolved, Incomplete, Follow-up Needed, Escalated or No Answer.',
                'Click Save Contact. It shows on the account under Phone Calls and in Notes.',
            ], 'Call reasons add up in Corral → Call Reasons, which Leads use to see why people are calling each week, so pick the closest one.'],
            [$jordan, 'Set up a payment arrangement', 'Billing & Payments', 'When a customer can\'t pay their balance at once and wants to spread it out.', [
                'Open the account in Corral (Customer Search → Search → click the account).',
                'In the Actions panel, open the -- Customer Service -- list and pick Billing - Payment Arrangement, then click Go.',
                'Enter the Amount to spread ($).',
                'Enter the number of Installments.',
                'Pick the First due date.',
                'Click Submit. The arrangement is added to the account\'s products and shows in Corral → Payment Plans.',
                'Add a note on the account saying what the customer agreed to (Saved Notes has a ready one).',
            ], "On a Friends & Family account the button says Request Lead Approval instead; it waits under \"Waiting for a Lead\" on the account until a Lead approves.\nPast-due notices stop while the arrangement is active.\nCustomers can set one up themselves in My Account → Payment Arrangement."],
            [$riley, 'Request a refund of a credit balance or deposit', 'Billing & Payments', 'When a customer has a credit balance (they paid more than they owe) or a deposit to be returned, and wants the money back.', [
                'Open the account in Corral.',
                'Check the balance in the Balances panel: a credit balance shows as a negative amount.',
                'In the Actions panel, open the -- Customer Service -- list, pick Billing - Request Refund and click Go.',
                'For Refund of, pick Credit balance or Deposit.',
                'Enter the Amount ($). It can\'t be more than the credit balance or the deposit held; the form tells you the most it can be.',
                'For Send by, pick Check, Card or ACH.',
                'Type the Reason.',
                'Click Submit. Everyone with the Refunds right gets a notification, and it waits in Caboose → Refunds.',
            ], 'You can\'t approve your own refund request. Finance approves it and marks it paid once the money goes out.'],
            [$finance, 'Approve a refund and mark it paid', 'Billing & Payments', 'For staff with the Refunds right, when a refund request comes in (you get a "Refund to approve" notification).', [
                'Go to Caboose → Refunds. Requests waiting on you are under Open.',
                'Check the account, amount, method and reason on the row. Click the account number if you need to see the account first.',
                'Click Approve, or Reject if it shouldn\'t be paid.',
                'Send the money the way the request says (check, card or ACH).',
                'Back on Caboose → Refunds, click Mark Paid on that row and confirm.',
            ], 'Credit balances that nobody has asked a refund for are listed under "Credit Balances Without a Refund" on the same page.'],
            [$lead, 'Answer a support ticket', 'Calls & Tickets', 'For the Ranger team, when a customer opens a ticket from My Account or by email.', [
                'Go to Ranger → Tickets and click the ticket.',
                'If nobody has it, click Pick Up so it\'s yours.',
                'Under Send by, pick My Account (they see it in My Account), Email (sent to the email on the ticket) or Log a phone call (if you called them).',
                'Type your reply in the message box.',
                'Under Then set the ticket to, pick Waiting on Customer if you asked them something, Solved if you fixed it, or Leave as is.',
                'Click Save.',
                'For things only the team should see, use the note form below the reply (Category, Action, Priority, Note) and click Add Note.',
            ], "A red \"Waiting 4h\" (or more) tag means the customer has waited that long for a staff reply; Ranger managers are told.\nAbout an hour after a ticket is solved, the customer gets a text (or email) asking how we did. Their rating shows on the ticket and in the team's approval numbers."],
            [$morgan, 'Turn on two-step sign-in', 'Your Account', 'Protects your sign-in with a code from your phone. Some roles must have it on.', [
                'Open the Account app and click Two-Step Sign-in.',
                'Under Turn On, type Your Password and click Set Up Two-Step Sign-in.',
                'On your phone, open an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password…) and add an account by entering the key shown. On the phone itself you can tap the link to fill it in.',
                'Type the 6-digit code the app shows into Code and click Turn On.',
                'Save Your Backup Codes: print them or write them down. Each one works once if you don\'t have your phone.',
            ], 'Lost your codes? On the same page, type your password and click Make New Backup Codes. The old ones stop working.'],
            [$finance, 'Send old balances to collections or write them off', 'Collections', 'For closed accounts that still owe money after the final bill. Needs the Refunds right.', [
                'Go to Caboose → Bad Debt. The list shows To decide.',
                'Tick the accounts to act on (the box in the header picks them all).',
                'In the list above the table pick Send to collections or Write off. For Write off, type why it\'s being written off.',
                'Click Do It to Picked.',
                'To send the collections agency the new accounts, click Collections File at the top. It downloads a file and marks them as sent.',
            ], 'Use the Show list to see accounts In collections or Written off. Each one gets a note on the account.'],
        ] as [$author, $title, $topic, $summary, $steps, $tips]) {
            GuideArticle::create(['title' => $title, 'topic' => $topic, 'summary' => $summary, 'steps' => $steps, 'tips' => $tips,
                'author_id' => $author, 'updated_by' => $author, 'views' => mt_rand(4, 60), 'created_at' => now()->subDays(mt_rand(10, 90)), 'updated_at' => now()->subDays(mt_rand(1, 9))]);
        }

        foreach ([
            ['Payment arrangement set up', 'Payment', 'Payment Arrangement Set up', '{first_name} agreed to a payment arrangement on {today}. Balance at the time: {balance}. Explained that past-due notices stop while the plan is kept and that a missed installment ends it.', true, $jordan],
            ['Balance and due date given', 'Billing', 'Balance Inquiry', 'Gave {first_name} their balance of {balance}, due {due_date}. Offered a payment link by text.', true, $morgan],
            ['Outage: sent to utility', 'Inquiry', 'Outage', 'Customer reported no power. Confirmed service is active on {plan}. Gave the utility\'s outage number and explained we don\'t restore power ourselves.', true, $riley],
            ['My callback note', null, null, 'Left a voicemail for {first_name} at {phone} — {me}', false, $morgan],
        ] as [$name, $cat, $act, $body, $shared, $uid]) {
            $acts = config('corral.note_categories')[$cat] ?? [];
            NoteTemplate::create(['name' => $name, 'category' => $cat && array_key_exists($cat, config('corral.note_categories')) ? $cat : null,
                'action' => $act && in_array($act, $acts, true) ? $act : null, 'body' => $body, 'shared' => $shared, 'user_id' => $uid, 'uses' => mt_rand(0, 40)]);
        }

        // Recent calls without a reason get one, so Call Reasons has weeks to show
        $reasons = config('corral.call_reasons');
        Phonecall::whereNull('disposition')->where('started_at', '>=', now()->subWeeks(12))->each(fn ($p) => $p->update(['disposition' => $reasons[$p->id % (count($reasons) - 1)]]));

        // One solved ticket waiting for its rating text, one open ticket that has waited too long
        if ($t = SupportTicket::whereNotNull('customer_id')->whereIn('status', ['solved', 'closed'])->whereNull('rating')->first()) {
            $t->update(['status' => 'solved', 'solved_at' => now()->subHours(2), 'rating_asked_at' => null]);
        }
        if ($t = SupportTicket::whereIn('status', ['new', 'open'])->first()) {
            $t->post('customer', 'Just checking in — is anyone looking at this?');
            $t->messages()->latest('id')->first()->update(['created_at' => now()->subHours(6)]);
        }
    }
}
