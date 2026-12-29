<?php

namespace App\Services;

use App\Models\ApiLog;
use App\Models\BillDispute;
use App\Models\Callback;
use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\CustomerFlag;
use App\Models\CustomerProduct;
use App\Models\CustomerTag;
use App\Models\DoNotCall;
use App\Models\EmailSuppression;
use App\Models\ErcotTransaction;
use App\Models\LeaveReason;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentPlan;
use App\Models\PlanTerm;
use App\Models\QueueLog;
use App\Models\ReferenceRow;
use App\Models\Refund;
use App\Models\ServiceAddress;
use App\Models\StarEntry;
use App\Models\User;
use App\Support\BillingChoices;
use App\Support\ContactPrefs;
use App\Support\DueDayLimit;
use App\Support\DuplicatePayment;
use App\Support\Hardship;
use App\Support\LowIncome;
use App\Support\PaymentExtensions;
use App\Support\Prepaid;
use App\Support\TextHours;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The account actions from the Corral "-- Status --" and "-- Customer Service --"
 * menus (listed in config/corral.php). Each method changes the account and returns
 * a message, or a URL to send the agent to. Every action also leaves a note.
 *
 * Actions that need an outside service (Experian, Stripe, email, SMS) record
 * honestly that nothing was sent when that service isn't configured.
 */
class AccountActions
{
    /** $user is the admin doing it; null when the customer does it in My Account ($source 'MyAccount'). */
    public function __construct(private Customer $c, private ?User $user, private string $source = 'Phone') {}

    private function who(): string
    {
        return $this->user?->name ?? 'Customer ('.$this->source.')';
    }

    /** @return array{0: string, 1: ?string} [message, redirect URL] */
    public function run(string $action, array $input): array
    {
        $method = Str::camel($action);
        $result = $this->{$method}($input);
        [$message, $url] = is_array($result) ? $result : [$result, null];

        if ($action !== 'delete-order') {
            $label = $this->label($action);
            $this->c->notes()->create(['user_id' => $this->user?->id, 'author' => $this->who(), 'disposition' => $label,
                'category' => 'Order', 'action' => $label, 'priority' => 'Low', 'body' => $label.': '.$message]);
        }

        return [$message, $url];
    }

    public static function exists(string $action): bool
    {
        return isset(config('corral.actions.status')[$action]) || isset(config('corral.actions.service')[$action]);
    }

    public function label(string $action): string
    {
        return (config('corral.actions.status')[$action] ?? config('corral.actions.service')[$action])[0];
    }

    // ---------- helpers ----------

    private function configured(string $integration): bool
    {
        return collect(config('admin.integrations.'.$integration.'.env'))->every(fn ($v) => filled($v));
    }

    private function integrationName(string $integration): string
    {
        return config('admin.integrations.'.$integration.'.name');
    }

    /** Leave the account's current order-flow queues and enter a new one. */
    private function moveToQueue(string $queue, ?string $note = null): void
    {
        QueueLog::where('customer_id', $this->c->id)->whereNull('exited_at')
            ->where('queue', 'like', 'QueueCart%')->where('queue', 'not like', 'QueueCartException%')->where('queue', 'not like', 'QueueCartVip%')
            ->update(['exited_at' => now()]);
        QueueLog::create(['customer_id' => $this->c->id, 'queue' => $queue, 'entered_at' => now(), 'note' => $note, 'user_id' => $this->user?->id]);
    }

    private function enterQueue(string $queue, ?string $note = null): void
    {
        QueueLog::create(['customer_id' => $this->c->id, 'queue' => $queue, 'entered_at' => now(), 'note' => $note, 'user_id' => $this->user?->id]);
    }

    private function ercot(string $type, string $label, ?string $date = null, string $purpose = 'request', ?string $esiid = null): ErcotTransaction
    {
        return ErcotTransaction::create(['customer_id' => $this->c->id, 'esiid' => $esiid ?? $this->c->esiid, 'trans_date' => today(),
            'purpose' => $purpose, 'scheduled_on' => $date ? Carbon::parse($date) : null, 'trans_type' => $type, 'label' => $label]);
    }

    private function addProduct(string $product, array $data = []): void
    {
        if (! $this->c->hasProduct($product)) {
            CustomerProduct::create(['customer_id' => $this->c->id, 'product' => $product, 'data' => $data ?: null, 'user_id' => $this->user?->id]);
            if ($field = config('corral.product_fields.'.$product)) {
                $this->c->update([$field => true]);
            }
        }
    }

    /** A system message to the customer (usage alerts …): same rules as staff messages (suppression list, text hours). */
    public function alert(string $channel, string $template, string $body): string
    {
        // How We Contact You: the customer's text / email / both choice for this topic, when they made one and it can be followed
        $choice = ContactPrefs::for($this->c, $template);
        $channels = $choice ? ContactPrefs::channels($this->c, $choice) : [];
        if (! $channels) {
            return $this->contact($channel, $template, $body);
        }
        $said = [];
        foreach ($channels as $ch) {
            if (! ContactPrefs::justSent($this->c, $template, $ch)) {
                $said[] = $this->contact($ch, $template, $body);
            }
        }

        return $said ? implode(' ', $said) : $channel.' "'.$template.'" already sent the way the customer asked ('.ContactPrefs::CHOICES[$choice].').';
    }

    /** A text that may go out at any hour (an urgency from config corral.text_hours.urgent, e.g. outage) */
    public function urgentText(string $template, string $body, string $urgency): string
    {
        return $this->contact('SMS', $template, $body, $urgency);
    }

    private function contact(string $channel, string $template, ?string $body = null, ?string $urgency = null): string
    {
        $integration = $channel === 'SMS' ? 'sms' : 'salesforce';
        if ($channel === 'Email' && EmailSuppression::has($this->c->email)) {
            ContactLog::create(['customer_id' => $this->c->id, 'channel' => $channel, 'template' => $template, 'body' => $body, 'status' => 'suppressed', 'user_id' => $this->user?->id]);

            return 'Email "'.$template.'" not sent: '.$this->c->email.' is on the suppression list (Rodeo → Emails).';
        }
        $ready = $this->configured($integration);
        // Texts: only 9 AM to 8 PM the customer's time; otherwise held until their 9 AM
        $when = $channel === 'SMS' ? TextHours::forNewText($this->c, $ready, $urgency) : ['status' => $ready ? 'queued' : 'not sent', 'send_after' => null];
        ContactLog::create(['customer_id' => $this->c->id, 'channel' => $channel, 'template' => $template, 'body' => $body,
            'phone' => $channel === 'SMS' ? $this->c->phone : null, 'sent_at' => null, 'user_id' => $this->user?->id] + $when);
        if ($when['status'] === 'held') {
            return 'Text "'.$template.'" held: it\'s '.now()->setTimezone(TextHours::timezone($this->c))->format('g:i A').' for the customer. It goes out at '.TextHours::describe($this->c, $when['send_after']).'.';
        }

        return $ready
            ? $channel.' "'.$template.'" queued for '.$this->integrationName($integration).'.'
            : $channel.' "'.$template.'" logged but not sent: '.$this->integrationName($integration).' is not configured.';
    }

    private function findAccount(string $account): Customer
    {
        $other = Customer::where('account', trim($account))->first();
        abort_if(! $other || $other->is($this->c), 422, 'Enter a different, existing account number.');

        return $other;
    }

    // ---------- Status ----------

    public function creditRun(array $in): string
    {
        $ok = $this->configured('experian');
        ApiLog::create(['customer_id' => $this->c->id, 'api' => 'Experian', 'action' => 'credit.check', 'status' => $ok ? 'not built' : 'skipped', 'created_at' => now(),
            'request' => ['body' => ['account' => $this->c->account, 'zip' => $this->c->zip]], 'response' => ['status' => $ok ? 'not built' : 'skipped', 'body' => ['message' => $ok ? 'The credit check client has not been built yet: nothing was sent.' : 'Experian is not configured: nothing was sent.']]]);

        return $ok ? 'Experian credentials are set, but the credit check client has not been built yet.' : 'Credit not run: Experian is not configured.';
    }

    public function creditMaxDeposit(array $in): string
    {
        $row = ReferenceRow::where('table_key', 'max-deposits')->get()->first(fn ($r) => str_starts_with($this->c->type, $r->cells[0] ?? '-'));
        $amount = (float) preg_replace('/[^\d.]/', '', $row->cells[1] ?? '400');
        LedgerEntry::create(['customer_id' => $this->c->id, 'kind' => 'debit', 'amount' => $amount, 'description' => 'Deposit', 'user_id' => $this->user?->id]);
        $this->c->update(['status' => 'Pending - Deposit Due']);
        $this->moveToQueue('QueueCartFulfilledDeposit');

        return 'Deposit of $'.number_format($amount, 2).' required.';
    }

    public function creditWaiveDeposit(array $in): string
    {
        $n = LedgerEntry::where('customer_id', $this->c->id)->where('kind', 'debit')->where('description', 'Deposit')->where('status', 'pending')->update(['status' => 'deleted']);
        $this->c->update(['status' => 'Pending - No Deposit Due']);

        return 'Deposit waived'.($n ? ' ('.$n.' pending deposit removed)' : '').'. Reason: '.$in['reason'];
    }

    public function sendToMarket(array $in): string
    {
        $type = $this->c->move_switch === 'move' ? ['814_16', 'MoveIn'] : ['814_01', 'Switch'];
        $this->ercot($type[0], $type[1], $in['date']);
        $this->c->update(['status' => 'Pending - Utility Not Answered', 'requested_start' => $in['date']]);
        $this->moveToQueue('QueueCartFulfilledRequested');

        return 'Enrollment ('.$type[0].' '.$type[1].') sent to ERCOT for '.$in['date'].'.';
    }

    public function tempDisconnect(array $in): string
    {
        $this->ercot('650_01', 'Disconnect for Non-Pay (temporary)', $in['date']);
        $this->c->update(['status' => 'Pending - Disconnect']);
        $this->moveToQueue('QueueCartDisconnectSent');

        return 'Temporary disconnect requested for '.$in['date'].'.';
    }

    public function disconnect(array $in): string
    {
        $this->ercot('650_01', 'Disconnect for Non-Pay', $in['date']);
        $this->c->update(['status' => 'Pending - Disconnect']);
        $this->moveToQueue('QueueCartDisconnect');

        return 'Disconnect requested for '.$in['date'].'.';
    }

    public function reconnect(array $in): string
    {
        $this->ercot('650_01', 'Reconnect', today()->toDateString());
        $this->c->update(['status' => 'Good - On Flow']);
        $this->moveToQueue('QueueCartReconnectSent');

        return 'Reconnect requested.';
    }

    public function moveOut(array $in): string
    {
        $this->ercot('814_24', 'Move Out', $in['date']);
        ServiceAddress::where('customer_id', $this->c->id)->whereNull('service_end')->update(['service_end' => $in['date']]);
        PlanTerm::where('customer_id', $this->c->id)->where('status', 'current')->update(['contract_end' => $in['date']]);
        $this->c->update(['status' => 'Moved Out']);
        $this->moveToQueue('QueueCartMvo');
        LeaveReason::record($this->c, $in['reason'] ?? null, $in['comment'] ?? null, $this->user ? 'corral' : 'myaccount', $this->user);

        return 'Move out scheduled for '.$in['date'].'.'.(! empty($in['reason']) ? ' Reason: '.(config('corral.leave_reasons')[$in['reason']] ?? $in['reason']).'.' : '');
    }

    public function cancelOrder(array $in): string
    {
        if ($this->c->ercotTransactions()->exists()) {
            $this->ercot('814_08', 'Cancel');
        }
        $this->c->update(['status' => 'Cancelled']);
        CustomerFlag::create(['customer_id' => $this->c->id, 'flag' => 'Order has been cancelled manually', 'user_id' => $this->user?->id, 'author' => $this->who()]);
        $this->moveToQueue('QueueCartCancel', $in['reason']);

        return 'Order cancelled. Reason: '.$in['reason'];
    }

    public function deleteOrder(array $in): array
    {
        Gate::authorize('delete');
        $account = $this->c->account;
        $this->c->delete();

        return ['Account '.$account.' deleted.', route('corral.customers.index')];
    }

    public function winback(array $in): string
    {
        $this->moveToQueue('QueueCartWinback');

        return 'Added to the winback queue. '.$this->contact('Email', 'Winback Offer');
    }

    public function clearExceptions(array $in): string
    {
        $was = $this->c->exception;
        $this->c->update(['exception' => null]);
        QueueLog::where('customer_id', $this->c->id)->whereNull('exited_at')->where('queue', 'like', 'QueueCartException%')->update(['exited_at' => now()]);
        CustomerFlag::where('customer_id', $this->c->id)->whereNull('removed_at')->where('flag', 'like', 'Exception:%')->update(['removed_at' => now()]);

        return $was ? 'Cleared exception: '.$was.'.' : 'No exceptions to clear.';
    }

    public function repairPlan(array $in): string
    {
        $terms = PlanTerm::where('customer_id', $this->c->id)->orderBy('contract_start')->get();
        $current = $terms->filter(fn ($t) => $t->contract_start && $t->contract_start->lte(today()))->last();
        foreach ($terms as $t) {
            $status = $current && $t->is($current) ? 'current' : ($t->contract_start && $t->contract_start->lte(today()) ? 'ended' : 'not started');
            if ($t->status !== $status) {
                $t->update(['status' => $status]);
            }
        }
        if ($current && $current->plan_id && $current->plan_id !== $this->c->plan_id) {
            $this->c->update(['plan_id' => $current->plan_id, 'rate_class' => $current->rate_class]);
        }

        return $current ? 'Current plan set to '.$current->rate_class.'.' : 'No plan term has started yet.';
    }

    public function undoLastPlan(array $in): string
    {
        $last = PlanTerm::where('customer_id', $this->c->id)->where('status', 'not started')->orderByDesc('ordered_at')->orderByDesc('id')->first();
        if (! $last) {
            return 'No pending plan to undo.';
        }
        $last->delete();

        return 'Removed pending plan '.$last->rate_class.'.';
    }

    public function addOrder(array $in): array
    {
        return ['Opened a new order for this premise.', route('corral.orders.create', ['esiid' => $this->c->esiid])];
    }

    /**
     * Merge a duplicate account into this one: its notes, bills, payments, credits, files, texts, calls, stars, payment
     * methods, tags and payment plans move here, its balance is added to this one, and it's marked as merged.
     */
    /** What a merge moves from the duplicate onto the account kept: table => label */
    public const MERGE_TABLES = ['notes' => 'notes', 'bills' => 'bills', 'payments' => 'payments', 'ledger_entries' => 'credits and charges', 'refunds' => 'refunds',
        'customer_files' => 'files', 'contact_logs' => 'texts and emails', 'phonecalls' => 'calls', 'star_entries' => 'star entries',
        'payment_methods' => 'payment methods', 'payment_plans' => 'payment plans', 'scheduled_payments' => 'scheduled payments',
        'support_tickets' => 'tickets', 'callbacks' => 'call backs', 'bill_disputes' => 'bill disputes', 'payment_extensions' => 'payment extensions',
        'meter_photos' => 'meter photos', 'meter_reads' => 'meter reads', 'contact_messages' => 'contact form messages', 'ai_conversations' => 'chats',
        'survey_responses' => 'survey answers', 'paperless_changes' => 'paperless changes', 'save_attempts' => 'save offers', 'work_items' => 'work items'];

    /** Before a merge: how many of each thing would move from the duplicate. [label => count], only the ones with any */
    public static function mergePreview(Customer $dup): array
    {
        $out = [];
        foreach (self::MERGE_TABLES as $table => $label) {
            if (Schema::hasTable($table) && ($n = DB::table($table)->where('customer_id', $dup->id)->count())) {
                $out[$label] = $n;
            }
        }
        if ($t = $dup->tags()->count()) {
            $out['tags'] = $t;
        }

        return $out;
    }

    public function mergeAccount(array $in): string
    {
        $dup = $this->findAccount($in['account']);
        abort_if($dup->merged_into_id, 422, 'Account '.$dup->account.' was already merged into another account.');
        $moved = [];
        // When this account already has AutoPay, the duplicate's AutoPay card comes over without it
        if (PaymentMethod::where('customer_id', $this->c->id)->where('autopay', true)->whereNull('removed_at')->exists()) {
            PaymentMethod::where('customer_id', $dup->id)->update(['autopay' => false]);
        }
        foreach (self::MERGE_TABLES as $table => $label) {
            $q = DB::table($table)->where('customer_id', $dup->id);
            if ($table === 'meter_reads') {   // one read per day per account: a day both have keeps this account's read
                $q->whereNotIn('read_on', DB::table('meter_reads')->where('customer_id', $this->c->id)->pluck('read_on'));
            }
            if (Schema::hasTable($table) && ($n = $q->update(['customer_id' => $this->c->id]))) {
                $moved[] = $n.' '.$label;
            }
        }
        foreach ($dup->tags()->pluck('tag') as $tag) {
            CustomerTag::firstOrCreate(['customer_id' => $this->c->id, 'tag' => $tag], ['user_id' => $this->user?->id]);
        }
        $dup->tags()->delete();
        $this->c->increment('balance', (float) $dup->balance);
        $dup->forceFill(['balance' => 0, 'merged_into_id' => $this->c->id])->save();
        $this->c->syncStars();
        $dup->syncStars();
        $list = $moved ? implode(', ', $moved) : 'nothing to move';
        $dup->notes()->create(['user_id' => $this->user?->id, 'author' => $this->who(), 'category' => 'Account', 'body' => 'Merged into account '.$this->c->account.' as a duplicate. Moved: '.$list.'.']);

        return 'Account '.$dup->account.' merged into this one. Moved: '.$list.'.';
    }

    // ---------- Customer Service ----------

    public function makePayment(array $in): string
    {
        // Same amount already paid today: staff tick "Yes, take a second payment" first
        if ($this->source !== 'MyAccount' && empty($in['confirm_duplicate']) && ($dup = DuplicatePayment::find($this->c, (float) $in['amount']))) {
            throw ValidationException::withMessages(['confirm_duplicate' => DuplicatePayment::message($dup).' Tick the box to take a second one.']);
        }
        $ok = $this->configured('stripe');
        Payment::create(['customer_id' => $this->c->id, 'reference' => 'PAY-'.strtoupper(Str::random(8)), 'paid_on' => today(), 'paid_time' => now()->format('H:i:s'),
            'amount' => $in['amount'], 'method' => 'Card', 'source' => $this->source, 'kind' => 'Balance Payment', 'payment_method_id' => $in['method'],
            'status' => $ok ? 'Failed' : 'Pending']);
        ApiLog::create(['customer_id' => $this->c->id, 'api' => 'Stripe', 'action' => 'charges.create', 'status' => $ok ? 'not built' : 'skipped', 'created_at' => now(),
            'request' => ['body' => ['amount' => (int) round($in['amount'] * 100), 'currency' => 'usd', 'description' => 'Payment for '.$this->c->account, 'source' => '•••• hidden']], 'response' => ['status' => $ok ? 'not built' : 'skipped', 'body' => ['message' => $ok ? 'The charge client has not been built yet: nothing was sent.' : 'Stripe is not configured: nothing was sent.']]]);

        return $ok
            ? 'Stripe credentials are set, but the charge client has not been built yet. Payment marked Failed.'
            : 'Payment of $'.number_format($in['amount'], 2).' recorded as Pending. The card was not charged: Stripe is not configured.';
    }

    /** Hardship hold (Leads): pauses the past-due steps until the date picked; disconnection can't be before it */
    public function hardshipHold(array $in): string
    {
        $until = Carbon::parse($in['until'])->startOfDay();
        $max = (int) config('billing.hardship.max_days');
        if ($until->lt(today()) || $until->gt(today()->addDays($max))) {
            throw ValidationException::withMessages(['until' => 'Pick a date from today up to '.$max.' days out ('.today()->addDays($max)->format('n/j/Y').').']);
        }
        $key = array_search($in['reason'], Hardship::REASONS, true) ?: 'other';
        $this->c->forceFill(['hardship_reason' => $key, 'hardship_until' => $until, 'hardship_note' => $in['note'], 'hardship_by' => $this->user?->id])->save();
        $this->c->notes()->create(['user_id' => $this->user?->id, 'author' => $this->who(), 'category' => 'Billing', 'action' => 'Hardship Hold', 'priority' => 'High',
            'body' => 'Hardship hold ('.Hardship::REASONS[$key].') until '.$until->format('n/j/Y').': past-due reminders and disconnect notices are paused. '.$in['note']]);

        return 'Hardship hold on until '.$until->format('n/j/Y').'. Past-due reminders and disconnect notices are paused until then.';
    }

    public function addBillCredit(array $in): string
    {
        LedgerEntry::create(['customer_id' => $this->c->id, 'kind' => 'credit', 'amount' => $in['amount'], 'description' => $in['description'], 'user_id' => $this->user?->id]);

        return 'Pending bill credit of $'.number_format($in['amount'], 2).' added.';
    }

    /** Ask for a refund: it waits in Caboose → Refunds for someone with the Refunds right, who is notified */
    public function refundRequest(array $in): string
    {
        $kind = $in['kind'] === 'Deposit' ? 'deposit' : 'balance';
        $limit = Refund::limitFor($this->c, $kind);
        if ((float) $in['amount'] > $limit + 0.001) {
            throw ValidationException::withMessages(['amount' => 'The most that can be refunded is $'.number_format($limit, 2).($kind === 'deposit' ? ' (deposit held).' : ' (credit balance).')]);
        }
        $refund = Refund::create(['customer_id' => $this->c->id, 'requested_by' => $this->user?->id, 'kind' => $kind, 'amount' => $in['amount'], 'method' => $in['method'], 'reason' => $in['reason']]);
        $refund->notifyApprovers();

        return 'Refund #'.$refund->id.' of $'.number_format((float) $in['amount'], 2).' requested. It waits for approval in Caboose → Refunds.';
    }

    public function waiveFee(array $in): string
    {
        $fee = LedgerEntry::where('customer_id', $this->c->id)->findOrFail($in['fee']);
        LedgerEntry::create(['customer_id' => $this->c->id, 'kind' => 'credit', 'amount' => $fee->amount, 'description' => 'Fee waived: '.$fee->description.' (#'.$fee->id.')', 'user_id' => $this->user?->id]);

        return 'Fee waived: '.$fee->description.' $'.number_format((float) $fee->amount, 2).' (a pending credit). Reason: '.$in['reason'];
    }

    public function openDispute(array $in): string
    {
        $d = BillDispute::create(['customer_id' => $this->c->id, 'bill_id' => $in['bill'], 'amount' => $in['amount'], 'reason' => $in['reason'],
            'due_by' => today()->addDays(config('billing.dispute_days')), 'opened_by' => $this->user?->id]);

        return 'Bill dispute #'.$d->id.' opened for $'.number_format((float) $in['amount'], 2).'. Past-due reminders pause until it\'s settled (by '.$d->due_by->format('n/j/Y').').';
    }

    public function paymentExtension(array $in): string
    {
        if ($why = PaymentExtensions::whyNot($this->c)) {
            throw ValidationException::withMessages(['action' => $why]);
        }
        $ext = PaymentExtensions::give($this->c, 'Corral', $this->user);

        return 'Payment extension: due date moved to '.$ext->to_date->format('n/j/Y').'.';
    }

    public function prepaid(array $in): string
    {
        $on = $in['on'] === 'On';
        $this->c->update(['prepaid' => $on, 'prepaid_alerted_at' => null]);

        return $on ? 'Prepaid on: low-funds alerts when about '.Prepaid::alertDays($this->c).' days are left.' : 'Prepaid off.';
    }

    /** Low-income discount: certified for config billing.low_income.months from the date given */
    public function lowIncome(array $in): string
    {
        $from = Carbon::parse($in['certified']);
        $until = $from->copy()->addMonths(config('billing.low_income.months'))->subDay();
        $this->c->update(['low_income_certified_on' => $from, 'low_income_expires_on' => $until, 'low_income_reminded_on' => null]);

        return 'Low-income discount on: certified '.$from->format('n/j/Y').' until '.$until->format('n/j/Y').' ('.LowIncome::label().'). Proof: '.$in['proof'];
    }

    public function lowIncomeEnd(array $in): string
    {
        abort_unless($this->c->low_income_certified_on, 422, 'This account isn\'t on the low-income discount.');
        $this->c->update(['low_income_expires_on' => today()->subDay()->lt($this->c->low_income_certified_on) ? $this->c->low_income_certified_on : today()->subDay()]);

        return 'Low-income discount ended. Reason: '.$in['reason'];
    }

    public function balanceAdjustment(array $in): string
    {
        Payment::create(['customer_id' => $this->c->id, 'reference' => 'ADJ-'.strtoupper(Str::random(8)), 'paid_on' => today(), 'paid_time' => now()->format('H:i:s'),
            'amount' => $in['amount'], 'method' => 'Adjustment', 'source' => 'Corral', 'kind' => 'Balance Adjustment', 'status' => 'Success']);
        $this->c->decrement('balance', $in['amount']);

        return 'Balance adjusted by -$'.number_format($in['amount'], 2).'. Reason: '.$in['description'];
    }

    public function paymentArrangement(array $in): string
    {
        $plan = PaymentPlan::start($this->c, 'Payment Arrangement', (float) $in['amount'], (int) $in['installments'], $in['date'], $this->user);
        $this->addProduct('Payment Arrangement', ['installments' => (int) $in['installments'], 'first_due' => $in['date'], 'payment_plan_id' => $plan->id]);
        CustomerFlag::create(['customer_id' => $this->c->id, 'flag' => 'VIP - Payment Arrangement', 'user_id' => $this->user?->id, 'author' => $this->who()]);
        $this->enterQueue('QueueCartVipPaymentarrangement');

        return 'Payment arrangement #'.$plan->id.': $'.number_format((float) $in['amount'], 2).' in '.$in['installments'].' installments starting '.$in['date'].'.';
    }

    public function deferredPaymentPlan(array $in): string
    {
        $plan = PaymentPlan::start($this->c, 'Deferred Payment Plan', (float) $in['amount'], (int) $in['installments'], $in['date'], $this->user);
        $this->addProduct('Deferred Payment Plan', ['installments' => (int) $in['installments'], 'first_due' => $in['date'], 'payment_plan_id' => $plan->id]);
        CustomerFlag::create(['customer_id' => $this->c->id, 'flag' => 'VIP - Deferred Payment Plan', 'user_id' => $this->user?->id, 'author' => $this->who()]);
        $this->enterQueue('QueueCartVipDeferredpayment');

        return 'Deferred payment plan #'.$plan->id.': $'.number_format((float) $in['amount'], 2).' in '.$in['installments'].' installments starting '.$in['date'].'.';
    }

    public function transferPayments(array $in): string
    {
        $other = $this->findAccount($in['account']);
        $payment = Payment::where('customer_id', $this->c->id)->findOrFail($in['payment']);
        $payment->update(['customer_id' => $other->id]);
        $other->notes()->create(['user_id' => $this->user?->id, 'author' => $this->who(), 'body' => 'Payment '.$payment->reference.' transferred in from account '.$this->c->account.'.']);

        return 'Payment '.$payment->reference.' moved to account '.$other->account.'.';
    }

    public function transferStars(array $in): string
    {
        $other = $this->findAccount($in['account']);
        $stars = (int) $in['stars'];
        abort_if($stars > $this->c->stars, 422, 'This account only has '.$this->c->stars.' stars.');
        StarEntry::create(['customer_id' => $this->c->id, 'reason' => 'Transferred to '.$other->account, 'stars' => -$stars, 'user_id' => $this->user?->id]);
        StarEntry::create(['customer_id' => $other->id, 'reason' => 'Transferred from '.$this->c->account, 'stars' => $stars, 'user_id' => $this->user?->id]);
        $this->c->syncStars();
        $other->syncStars();

        return $stars.' stars transferred to account '.$other->account.'.';
    }

    public function balancedBilling(array $in): string
    {
        [$amount, $bills] = BillingChoices::balanced($this->c);
        if ($amount === null) {
            throw ValidationException::withMessages(['action' => 'Balanced Billing needs at least '.BillingChoices::MIN_BILLS.' bills to work out the monthly amount; this account has '.$bills.'.']);
        }
        $this->addProduct('Balanced Billing');
        BillingChoices::startBalanced($this->c);
        $this->enterQueue('QueueCartBalancedBilling');

        return 'Balanced billing set up: $'.number_format($amount, 2).' a month (the average of the last '.$bills.' bills).';
    }

    /** Book a call back (Corral → Call Backs) */
    public function scheduleCallback(array $in): string
    {
        if (DoNotCall::has($this->c->phone)) {
            throw ValidationException::withMessages(['day' => $this->c->phone.' is on the Do Not Call list, so a call back can\'t be booked to it.']);
        }
        // My Account books a window (window = its start time); staff book an exact time
        $window = ! empty($in['window']);
        $at = $window ? (array_key_exists($in['day'], Callback::days()) && Callback::windows($in['day'])->has($in['window']) ? Carbon::parse($in['day'].' '.$in['window'], Callback::tz())->utc() : null)
            : Callback::at($in['day'], $in['time']);
        if (! $at) {
            throw ValidationException::withMessages([$window ? 'window' : 'time' => 'That time can\'t be booked: pick a later time on a business day.']);
        }
        Callback::open()->where('customer_id', $this->c->id)->update(['status' => 'cancelled', 'outcome' => 'Replaced by a new call back', 'done_at' => now()]);
        $cb = Callback::create(['customer_id' => $this->c->id, 'phone' => $in['phone'] ?? $this->c->phone, 'call_at' => $at, 'call_until' => $window ? $at->copy()->addMinutes((int) config('corral.callbacks.window_minutes')) : null, 'reason' => $in['reason'],
            'details' => $in['details'] ?? null, 'via' => $this->user ? 'corral' : 'myaccount', 'user_id' => $this->user?->id]);

        return 'Call back #'.$cb->id.' booked for '.$cb->whenLabel().' ('.$cb->reason.') at '.$cb->phone.'.';
    }

    /** Pick the day of the month the bill is due */
    public function language(array $in): string
    {
        $old = $this->c->language ?: 'English';
        $this->c->update(['language' => $in['language']]);

        return 'Language for emails and texts: '.$in['language'].($old !== $in['language'] ? ' (was '.$old.')' : '').'.';
    }

    public function dueDay(array $in): string
    {
        $old = $this->c->bill_due_day;
        if ($old === (int) $in['day']) {
            return 'Bills already due on '.BillingChoices::dayLabel($old).' of each month (no change).';
        }
        if ($why = DueDayLimit::refusal($this->c)) {
            throw ValidationException::withMessages(['day' => $why]);
        }
        $this->c->update(['bill_due_day' => (int) $in['day']]);
        DueDayLimit::record($this->c, $old, (int) $in['day'], $this->who());
        $next = BillingChoices::nextDue($this->c);

        return 'Bills due on '.BillingChoices::dayLabel((int) $in['day']).' of each month'.($old ? ' (was '.BillingChoices::dayLabel($old).')' : '').'. Next due date: '.$next?->format('n/j/Y').'.';
    }

    public function transferService(array $in): string
    {
        $old = $this->c->esiid;
        $moveIn = Carbon::parse($in['date']);
        // Stop at the old home on its own day if given (My Account move wizard), else the day before the move-in
        $stop = ! empty($in['stop_date']) ? Carbon::parse($in['stop_date']) : $moveIn->copy()->subDay();
        ServiceAddress::where('customer_id', $this->c->id)->whereNull('service_end')->update(['service_end' => $stop]);
        ServiceAddress::create(['customer_id' => $this->c->id, 'esiid' => $in['esiid'], 'street' => $in['street'], 'city' => $in['city'], 'zip' => $in['zip'], 'ordered_at' => now(), 'service_start' => $moveIn]);
        $this->ercot('814_24', 'Move Out', $stop->toDateString(), 'request', $old);
        $this->ercot('814_16', 'MoveIn', $moveIn->toDateString(), 'request', $in['esiid']);
        $this->c->update(['address' => $in['street'], 'city' => $in['city'], 'zip' => $in['zip'], 'esiid' => $in['esiid']]);
        $this->moveToQueue('QueueCartTransition');

        return 'Service transferring to '.$in['street'].', '.$in['city'].' on '.$moveIn->toDateString().'.';
    }

    public function changePlan(array $in): array
    {
        return ['Opened Renew / Change Plan.', route('corral.orders.create', ['renew' => $this->c->account])];
    }

    public function spendStars(array $in): array
    {
        return ['Opened Spend Stars.', route('corral.customers.stars', $this->c)];
    }

    public function resetLogin(array $in): string
    {
        return 'MyAccount login reset requested. '.$this->contact('Email', 'MyAccount - Password Reset');
    }

    public function addAuthorizedUser(array $in): string
    {
        $users = $this->c->authorized_users ?? [];
        $users[] = array_filter(['name' => $in['name'], 'phone' => $in['phone'], 'relationship' => $in['relationship'] ?? null, 'added' => today()->toDateString()]);
        $this->c->update(['authorized_users' => $users]);

        return $in['name'].(filled($in['relationship'] ?? null) ? ' ('.$in['relationship'].')' : '').' added as an authorized user.';
    }

    public function sendEmail(array $in): string
    {
        $sig = $this->user?->signature;   // your Email Signature (Account → Settings)

        return $this->contact('Email', $in['template'], rtrim($in['message']).($sig ? "\n\n".$sig : ''));
    }

    public function sendText(array $in): string
    {
        return $this->contact('SMS', 'Agent text', $in['message'], $in['urgency'] ?? null);
    }

    /** The customer's own window for routine texts (urgent ones still go any time). */
    public function textHours(array $in): string
    {
        $this->c->update(['text_start_hour' => (int) $in['start'], 'text_end_hour' => (int) $in['end']]);

        return 'Routine texts now only '.TextHours::windowLabel($this->c->fresh()).' the customer\'s time.';
    }

    public function testMeter(array $in): string
    {
        $this->ercot('650_01', 'Meter Test Request');
        $this->enterQueue('QueueCartMeterTest');

        return 'Meter test requested.';
    }

    public function reread(array $in): string
    {
        $this->ercot('650_01', 'Meter Re-Read Request');
        $this->enterQueue('QueueCartMeterRead');

        return 'Meter re-read requested.';
    }

    public function requestUsage(array $in): string
    {
        $this->ercot('867_03', 'Usage Request');
        $this->enterQueue('QueueCartUsagerequest');

        return 'Usage requested from the utility.';
    }
}
