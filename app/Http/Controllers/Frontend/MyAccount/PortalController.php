<?php

namespace App\Http\Controllers\Frontend\MyAccount;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\CustomerFile;
use App\Models\EmailTemplate;
use App\Models\Market;
use App\Models\OptOut;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\PlanTerm;
use App\Models\ReferralPayout;
use App\Models\Refund;
use App\Models\ScheduledPayment;
use App\Models\WorkItem;
use App\Models\ZipRange;
use App\Services\AccountActions;
use App\Services\Catalog;
use App\Services\Products;
use App\Services\Rewards;
use App\Support\AccountWatch;
use App\Support\BillExplainer;
use App\Support\BillingChoices;
use App\Support\BillPdf;
use App\Support\CombinedStatementPdf;
use App\Support\ContactPrefs;
use App\Support\CustomerReminders;
use App\Support\CustomerText;
use App\Support\DuplicatePayment;
use App\Support\Feature;
use App\Support\MoveDate;
use App\Support\PaymentExtensions;
use App\Support\PaymentHistoryPdf;
use App\Support\Renewals;
use App\Support\ServiceOrder;
use App\Support\TextHours;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * My Account: the customer's own view of their account. Changes go through the
 * same services Corral uses (AccountActions, Products, Rewards), so agents see
 * every change in the account's notes and history.
 */
class PortalController extends Controller
{
    /** The signed-in My Account login. */
    private function login(Request $request): Customer
    {
        return $request->user('customer');
    }

    /** The property (account) being viewed: the login itself, or one of its linked properties picked in the switcher. */
    private function c(Request $request): Customer
    {
        $login = $this->login($request);
        $id = $request->session()->get('ma_property');

        return $id && $id !== $login->id ? ($login->properties()->firstWhere('id', $id) ?? $login) : $login;
    }

    /** Payment methods usable for a property: its own and the login's (a business pays every location from one card). */
    private function methodsFor(Request $request, Customer $c)
    {
        return PaymentMethod::whereIn('customer_id', array_unique([$c->id, $this->login($request)->id]))->whereNull('removed_at')->orderByDesc('autopay')->get();
    }

    /** Switch to another property under this login; ?to= picks the page to land on (pay, bills, dashboard). */
    public function switchProperty(Request $request, string $account): RedirectResponse
    {
        $p = $this->login($request)->properties()->firstWhere('account', $account);
        abort_unless($p, 404);
        $request->session()->put('ma_property', $p->id);
        $to = in_array($request->input('to'), ['pay', 'bills', 'dashboard'], true) ? $request->input('to') : 'dashboard';

        return redirect()->route('myaccount.'.$to)->with('status', 'Now viewing '.$p->propertyLabel().' (account '.$p->account.').');
    }

    private function actions(Request $request): AccountActions
    {
        return new AccountActions($this->c($request), null, 'MyAccount');
    }

    public function dashboard(Request $request): View
    {
        $c = $this->c($request)->load(['plan', 'bills', 'paymentMethods']);

        return view('frontend.myaccount.dashboard', [
            'c' => $c,
            'lastBill' => $c->bills->sortByDesc('billed_on')->first(),
            'term' => $c->planTerms()->where('status', 'current')->first() ?? $c->planTerms()->latest('ordered_at')->first(),
            'usage' => $c->bills->sortBy('billed_on')->take(-12)->values(),
            'messages' => $c->contactLogs()->limit(3)->get(),
        ]);
    }

    public function bills(Request $request): View
    {
        $c = $this->c($request);

        return view('frontend.myaccount.bills', ['c' => $c, 'bills' => $c->bills()->whereNull('held_at')->orderByDesc('billed_on')->get(), 'payments' => $c->payments()->orderByDesc('paid_on')->limit(24)->get()]);
    }

    /** Pick the day of the month bills are due */
    public function dueDay(Request $request): RedirectResponse
    {
        $data = $request->validate(['day' => ['required', 'integer', 'between:1,28']]);
        DB::transaction(fn () => $this->actions($request)->run('due-day', $data));
        $c = $this->c($request)->fresh();

        return redirect()->to(route('myaccount.bills').'#due-date')->with('status', 'Saved: your bills will be due on '.BillingChoices::dayLabel($c->bill_due_day).' of each month.');
    }

    /** Remind me N days before my bill is due (or never) */
    public function dueReminder(Request $request): RedirectResponse
    {
        $days = $request->validate(['days' => ['nullable', Rule::in(config('billing.due_reminder_choices'))]])['days'] ?? null;
        $this->c($request)->update(['due_reminder_days' => $days, 'due_reminded_for' => null]);

        return redirect()->to(route('myaccount.bills').'#due-date')->with('status', $days ? 'Saved: we\'ll remind you '.$days.' '.str('day')->plural((int) $days).' before your bill is due.' : 'Due date reminders are off.');
    }

    /** A one-time due date push (config billing.extension) */
    public function moreTime(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        if ($why = PaymentExtensions::whyNot($c)) {
            return redirect()->to(route('myaccount.bills').'#more-time')->withErrors(['more_time' => $why]);
        }
        $ext = DB::transaction(fn () => PaymentExtensions::give($c, 'My Account'));

        return redirect()->to(route('myaccount.bills').'#more-time')->with('status', 'Done: your bill is now due '.$ext->to_date->format('l, F j').'.');
    }

    public function prepaidAlert(Request $request): RedirectResponse
    {
        $days = $request->validate(['days' => ['required', 'integer', 'between:1,14']])['days'];
        $this->c($request)->update(['prepaid_alert_days' => $days, 'prepaid_alerted_at' => null]);

        return redirect()->to(route('myaccount.dashboard').'#prepaid')->with('status', 'Saved: we\'ll tell you when about '.$days.' '.str('day')->plural((int) $days).' of funds are left.');
    }

    public function insights(Request $request): View
    {
        $c = $this->c($request);
        $bills = $c->bills()->whereNull('held_at')->orderBy('billed_on')->get();

        return view('frontend.myaccount.insights', ['c' => $c, 'bills' => $bills->take(-12)->values(), 'avg' => $bills->avg('kwh'), 'max' => max(1, (int) $bills->max('kwh'))]);
    }

    // ---------- Pay bill / payment methods ----------

    /** Pay Bill: pick an amount (balance, past due, last bill or another amount) and pay now or at a date and time. */
    public function payForm(Request $request): View
    {
        $c = $this->c($request);

        return view('frontend.myaccount.pay', ['c' => $c, 'methods' => $this->methodsFor($request, $c), 'amounts' => $this->amounts($c),
            'scheduled' => $c->scheduledPayments()->with('method')->where('status', 'scheduled')->get(),
            'recent' => $c->scheduledPayments()->with('method')->where('status', '!=', 'scheduled')->latest('updated_at')->limit(5)->get(),
            'properties' => $this->login($request)->properties()]);
    }

    /** The amounts offered on Pay Bill: key => [label, amount, note]. */
    private function amounts(Customer $c): array
    {
        $last = $c->bills()->whereNull('held_at')->orderByDesc('billed_on')->first();
        $pastDue = $c->due_date && $c->due_date->isPast() ? max(0, (float) $c->balance) : 0;

        return array_filter([
            'balance' => $c->balance > 0 ? ['Current balance', (float) $c->balance, $c->due_date ? 'Due '.$c->due_date->format('M j, Y') : null] : null,
            'past_due' => $pastDue > 0 ? ['Past due amount', $pastDue, 'Pay this to avoid a late fee or disconnection'] : null,
            'last_bill' => $last ? ['Last bill', (float) $last->amount, 'Billed '.$last->billed_on->format('M j, Y')] : null,
            'other' => ['Another amount', null, 'Pay part of your balance, or extra toward your next bill'],
        ]);
    }

    public function pay(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        $amounts = $this->amounts($c);
        $data = $request->validate([
            'choice' => ['required', Rule::in(array_keys($amounts))],
            'amount' => ['nullable', 'required_if:choice,other', 'numeric', 'min:1', 'max:10000'],
            'method' => ['required', Rule::in($this->methodsFor($request, $c)->pluck('id')->all())],
            'when' => ['required', 'in:now,later'],
            'pay_date' => ['nullable', 'required_if:when,later', 'date', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(60)->toDateString()],
            'pay_time' => ['nullable', 'required_if:when,later', 'date_format:H:i'],
            // Split between two payment methods: the second one and how much goes on the first
            'split' => ['nullable', 'boolean'],
            'method_2' => ['nullable', 'required_if:split,1', 'different:method', Rule::in($this->methodsFor($request, $c)->pluck('id')->all())],
            'split_amount' => ['nullable', 'required_if:split,1', 'numeric', 'min:1'],
        ], ['pay_date.before_or_equal' => 'Pick a date within the next 60 days.', 'amount.required_if' => 'Enter the amount to pay.',
            'method_2.required_if' => 'Pick the second payment method.', 'method_2.different' => 'Pick two different payment methods to split between.', 'split_amount.required_if' => 'Enter how much goes on the first payment method.']);
        $amount = $data['choice'] === 'other' ? round((float) $data['amount'], 2) : $amounts[$data['choice']][1];
        // [[method id, amount], …]: one payment, or two when split
        $parts = [[(int) $data['method'], $amount]];
        if ($request->boolean('split')) {
            $first = round((float) $data['split_amount'], 2);
            if ($first >= $amount) {
                return back()->withInput()->withErrors(['split_amount' => 'The first payment method has to cover less than the $'.number_format($amount, 2).' total, so the rest goes on the second.']);
            }
            $parts = [[(int) $data['method'], $first], [(int) $data['method_2'], round($amount - $first, 2)]];
        }

        // The same amount was already paid today: ask before charging again
        if ($data['when'] === 'now' && ! $request->boolean('confirm_duplicate')) {
            foreach ($parts as [, $part]) {
                if ($dup = DuplicatePayment::find($c, $part)) {
                    return back()->withInput()->withErrors(['confirm_duplicate' => DuplicatePayment::message($dup, true).' Is this a second payment?']);
                }
            }
        }
        if ($data['when'] === 'later') {
            $at = Carbon::parse($data['pay_date'].' '.$data['pay_time']);
            if ($at->lte(now()->addMinutes(5))) {
                return back()->withInput()->withErrors(['pay_time' => 'Pick a time at least a few minutes from now, or choose Pay now.']);
            }
            foreach ($parts as [$method, $part]) {
                $c->scheduledPayments()->create(['payment_method_id' => $method, 'amount' => $part, 'pay_at' => $at]);
            }
            $c->notes()->create(['author' => 'Customer (MyAccount)', 'category' => 'Payment', 'action' => 'Scheduled Payment', 'priority' => 'Low',
                'body' => 'Scheduled a $'.number_format($amount, 2).' payment for '.$at->format('M j, Y g:i A').' in My Account'.(count($parts) > 1 ? ', split $'.number_format($parts[0][1], 2).' + $'.number_format($parts[1][1], 2).' on two payment methods' : '').'.']);

            return redirect()->route('myaccount.pay')->with('status', 'Payment of $'.number_format($amount, 2).(count($parts) > 1 ? ' (split on two payment methods)' : '').' scheduled for '.$at->format('l, M j \a\t g:i A').'. You can cancel it here until then.');
        }
        $messages = DB::transaction(fn () => collect($parts)->map(fn ($p) => $this->actions($request)->run('make-payment', ['amount' => $p[1], 'method' => $p[0]])[0])->all());

        return redirect()->route('myaccount.bills')->with('status', count($parts) > 1 ? 'Split payment: '.implode(' ', $messages) : $messages[0]);
    }

    public function cancelScheduled(Request $request, ScheduledPayment $scheduled): RedirectResponse
    {
        abort_unless($scheduled->customer_id === $this->c($request)->id && $scheduled->status === 'scheduled', 404);
        $scheduled->update(['status' => 'canceled']);

        return back()->with('status', 'Scheduled payment of $'.number_format($scheduled->amount, 2).' canceled.');
    }

    public function methods(Request $request): View
    {
        $c = $this->c($request);

        return view('frontend.myaccount.methods', ['c' => $c, 'methods' => $c->paymentMethods()->whereNull('removed_at')->get(),
            'cards' => collect(config('admin.integrations.stripe.env'))->every(fn ($v) => filled($v))]);
    }

    /** Change the move-in or start date, until the order goes to the utility (App\Support\MoveDate) */
    public function moveDate(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        abort_unless(MoveDate::changeable($c, ServiceOrder::for($c)), 403);
        $md = config('billing.move_date');
        $data = $request->validate(['requested_start' => ['required', 'date', 'after_or_equal:'.today()->addDays($md['min_days'])->toDateString(), 'before_or_equal:'.today()->addDays($md['max_days'])->toDateString()]], [
            'requested_start.after_or_equal' => 'Pick a date at least '.$md['min_days'].' days from today.', 'requested_start.before_or_equal' => 'Pick a date within '.$md['max_days'].' days.']);
        $new = Carbon::parse($data['requested_start']);
        $old = $c->requested_start;
        $c->forceFill(['requested_start' => $new])->save();
        $c->notes()->create(['author' => 'MyAccount', 'category' => 'Service', 'priority' => 'High',
            'body' => 'Customer changed the requested start date from '.($old?->format('n/j/Y') ?? 'none').' to '.$new->format('n/j/Y').' in My Account (before the order went to the utility).']);
        AccountWatch::tell($c->id, 'start date changed', ($old?->format('n/j/Y') ?? 'none').' → '.$new->format('n/j/Y'));

        return redirect()->to(route('myaccount.dashboard').'#move-date')->with('status', 'Your date is now '.$new->format('l, F j').'.');
    }

    /** When AutoPay runs: on the due date or a few days before (config billing.autopay_days_before) */
    public function autopayDays(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        $data = $request->validate(['autopay_days_before' => ['required', 'integer', Rule::in(config('billing.autopay_days_before'))]]);
        $c->forceFill(['autopay_days_before' => (int) $data['autopay_days_before'] ?: null])->save();
        $c->notes()->create(['author' => 'MyAccount', 'category' => 'Billing', 'body' => 'AutoPay set to run '.((int) $data['autopay_days_before'] ? $data['autopay_days_before'].' days before the due date' : 'on the due date').'.']);

        return redirect()->to(route('myaccount.methods').'#autopay-day')->with('status', 'Saved. AutoPay runs '.((int) $data['autopay_days_before'] ? $data['autopay_days_before'].' days before your due date.' : 'on your due date.'));
    }

    /** Skip AutoPay for the next bill only (config billing.autopay_skip_min_days before AutoPay would run) */
    public function skipAutopay(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        abort_unless(Feature::on('skip_autopay'), 404);
        $due = BillingChoices::nextDue($c);
        $runs = $due?->copy()->subDays((int) $c->autopay_days_before);
        abort_unless($c->paymentMethods()->whereNull('removed_at')->where('autopay', true)->exists() && $due, 422, 'AutoPay isn\'t set up, or there\'s no bill due.');
        if ((int) today()->diffInDays($runs, false) < (int) config('billing.autopay_skip_min_days')) {
            return redirect()->to(route('myaccount.methods').'#autopay-day')->withErrors(['skip' => 'AutoPay runs '.$runs->format('l, F j').', too soon to skip it. Call us at '.config('brand.phone').' if you need help.']);
        }
        $c->forceFill(['autopay_skip_due' => $due->toDateString()])->save();
        $c->notes()->create(['author' => 'MyAccount', 'category' => 'Billing', 'action' => 'AutoPay Skipped', 'body' => 'Customer skipped AutoPay for the bill due '.$due->format('n/j/Y').'. They pay that one another way; AutoPay continues after.']);

        return redirect()->to(route('myaccount.methods').'#autopay-day')->with('status', 'AutoPay is skipped for the bill due '.$due->format('F j').'. Please pay that bill another way. AutoPay picks up again with your next bill.');
    }

    public function unskipAutopay(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        if ($c->autopay_skip_due) {
            $c->notes()->create(['author' => 'MyAccount', 'category' => 'Billing', 'action' => 'AutoPay Skip Undone', 'body' => 'Customer undid the AutoPay skip for the bill due '.$c->autopay_skip_due->format('n/j/Y').'.']);
            $c->forceFill(['autopay_skip_due' => null])->save();
        }

        return redirect()->to(route('myaccount.methods').'#autopay-day')->with('status', 'AutoPay will pay your next bill as usual.');
    }

    public function removeMethod(Request $request, PaymentMethod $method): RedirectResponse
    {
        abort_unless($method->customer_id === $this->c($request)->id, 404);
        $method->update(['removed_at' => now(), 'autopay' => false]);

        return back()->with('status', 'Payment method removed.');
    }

    public function defaultMethod(Request $request, PaymentMethod $method): RedirectResponse
    {
        $c = $this->c($request);
        abort_unless($method->customer_id === $c->id && ! $method->removed_at, 404);
        PaymentMethod::where('customer_id', $c->id)->update(['autopay' => false]);
        $method->update(['autopay' => true]);

        return back()->with('status', $method->label().' is now used for AutoPay.');
    }

    // ---------- AutoPay, Paperless, Peak Perks, Pick Your Due Date ----------

    /** Products: every product on one page, the same card for each. */
    public function products(Request $request): View
    {
        $c = $this->c($request);
        $on = $c->products()->whereNull('removed_at')->pluck('product')->all();

        return view('frontend.myaccount.products', ['c' => $c, 'products' => config('myaccount.products'), 'on' => $on,
            'hasMethod' => $this->methodsFor($request, $c)->isNotEmpty()]);
    }

    /** The old one-product pages land on that product's card. */
    public function product(string $product): RedirectResponse
    {
        abort_unless(config('myaccount.products.'.$product), 404);

        return redirect()->to(route('myaccount.products').'#'.$product);
    }

    public function toggleProduct(Request $request, string $product): RedirectResponse
    {
        [$name, , , $how] = config('myaccount.products.'.$product) ?? abort(404);
        abort_unless($how === 'self', 404);
        $c = $this->c($request);
        $on = $request->validate(['enroll' => ['required', 'boolean']])['enroll'];
        if ($on && $name === 'AutoPay' && $this->methodsFor($request, $c)->isEmpty()) {
            return back()->withErrors(['enroll' => 'Add a payment method before turning on AutoPay.']);
        }
        if ($on && $name === 'Balanced Billing' && BillingChoices::balanced($c)[0] === null) {
            return back()->withErrors(['enroll' => 'Balanced Billing needs at least '.BillingChoices::MIN_BILLS.' bills to work out your monthly amount.']);
        }
        // Paperless: the email address is checked first. Bills only start going by email once the customer clicks the link we send.
        if ($on && $name === 'Paperless Billing' && Feature::on('paperless_confirm')) {
            if (! $c->email || $c->email_bounced_at) {
                return back()->withErrors(['enroll' => $c->email ? 'Emails to '.$c->email.' aren\'t getting through. Update your email in Profile & Preferences first.' : 'Add an email address in Profile & Preferences first.']);
            }
            $link = URL::temporarySignedRoute('paperless.confirm', now()->addDays(7), ['customer' => $c->account, 'e' => substr(hash('sha256', mb_strtolower($c->email)), 0, 16)]);
            (new AccountActions($c, null, 'MyAccount'))->alert('Email', 'Paperless email check', CustomerText::get($c, 'paperless_confirm', ['url' => $link]));
            $c->forceFill(['paperless_pending_at' => now(), 'paperless_pending_email' => $c->email])->save();
            $c->notes()->create(['author' => 'Customer (MyAccount)', 'category' => 'Products', 'action' => 'Paperless Requested', 'priority' => 'Low',
                'body' => 'Asked for Paperless Billing in My Account. Confirmation link emailed to '.$c->email.'; paperless starts when they click it.']);

            return redirect()->to(route('myaccount.products').'#'.$product)->with('status', 'We emailed a link to '.$c->email.'. Paperless Billing starts when you click it (the link works for 7 days).');
        }
        if (! $on && $name === 'Paperless Billing') {
            $c->forceFill(['paperless_pending_at' => null, 'paperless_pending_email' => null])->save();
        }
        $on ? Products::add($c, $name) : Products::remove($c, $name);
        $c->notes()->create(['author' => 'Customer (MyAccount)', 'category' => 'Products', 'action' => ($on ? 'Add ' : 'Remove ').$name, 'priority' => 'Low',
            'body' => ($on ? 'Enrolled in ' : 'Un-enrolled from ').$name.' in My Account.']);

        return redirect()->to(route('myaccount.products').'#'.$product)->with('status', $on ? 'You\'re enrolled in '.$name.'.' : $name.' is turned off.');
    }

    /** The link in the paperless email: turns Paperless Billing on (signed; no sign-in needed) */
    public function confirmPaperless(Request $request, Customer $customer): View
    {
        $ok = $customer->paperless_pending_at && $customer->email && $customer->paperless_pending_email === $customer->email
            && hash_equals(substr(hash('sha256', mb_strtolower($customer->email)), 0, 16), (string) $request->query('e'));
        if ($ok) {
            Products::add($customer, 'Paperless Billing');
            $customer->forceFill(['paperless_pending_at' => null, 'paperless_pending_email' => null])->save();
            $customer->notes()->create(['author' => 'Customer (email link)', 'category' => 'Products', 'action' => 'Add Paperless Billing', 'priority' => 'Low',
                'body' => 'Confirmed '.$customer->email.' from the email link. Paperless Billing is on.']);
        }

        return view('frontend.paperless-confirm', ['ok' => $ok, 'already' => ! $ok && $customer->hasProduct('Paperless Billing'), 'email' => $customer->email]);
    }

    // ---------- Profile, password, authorized users, linked accounts ----------

    public function profile(Request $request): View
    {
        return view('frontend.myaccount.profile', ['c' => $this->c($request)]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        $wasIn = $c->marketing_opt_in;
        $why = $request->validate(['opt_out_reason' => ['nullable', Rule::in(array_keys(config('corral.opt_out_reasons')))], 'opt_out_comment' => ['nullable', 'string', 'max:500']]);
        $c->update($request->validate([
            'email' => ['required', 'email', 'max:200'],
            'phone' => ['required', 'regex:/^\D*(\d\D*){10}$/'],
            'phone_type' => ['required', Rule::in(['mobile', 'landline', 'voip'])],
            'language' => ['required', Rule::in(['English', 'Spanish'])],
            'preferred_name' => ['nullable', 'string', 'max:60'],
            'billing_street' => ['required', 'string', 'max:200'],
            'billing_city' => ['required', 'string', 'max:100'],
            'billing_state' => ['required', 'string', 'size:2'],
            'billing_zip' => ['required', 'digits:5'],
            // Birthday (optional, month and day only) for Rangler Rewards birthday stars
            'birth_month' => ['nullable', 'integer', 'between:1,12', 'required_with:birth_day'],
            'birth_day' => ['nullable', 'integer', 'between:1,31', 'required_with:birth_month', function ($attr, $v, $fail) use ($request) {
                if ($v && $request->filled('birth_month') && ! checkdate((int) $request->input('birth_month'), (int) $v, 2024)) {
                    $fail('That month doesn\'t have that many days.');
                }
            }],
        ], ['birth_month.required_with' => 'Pick the month too.', 'birth_day.required_with' => 'Pick the day too.']) + ['marketing_opt_in' => $request->boolean('marketing_opt_in')]);
        if ($wasIn && ! $c->marketing_opt_in) {   // turned off: why
            OptOut::record($c, $why['opt_out_reason'] ?? null, $why['opt_out_comment'] ?? null, 'myaccount');
        }

        return back()->with('status', 'Profile saved.');
    }

    /** Bills: send my whole credit balance back (waits for approval in Caboose → Refunds like any refund). */
    public function creditRefund(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        $data = $request->validate(['method' => ['required', Rule::in(['Check', 'Card'])]]);
        if ((float) $c->balance >= 0) {
            throw ValidationException::withMessages(['method' => 'Your account doesn\'t have a credit to refund.']);
        }
        if (Refund::where('customer_id', $c->id)->where('kind', 'balance')->whereIn('status', ['requested', 'approved'])->exists()) {
            throw ValidationException::withMessages(['method' => 'Your credit refund is already on its way.']);
        }
        DB::transaction(fn () => $this->actions($request)->run('refund-request', ['kind' => 'Credit balance', 'amount' => abs((float) $c->balance), 'method' => $data['method'], 'reason' => 'Asked for in My Account']));

        return redirect()->to(route('myaccount.bills').'#refunds')->with('status', 'Refund of your $'.number_format(abs((float) $c->balance), 2).' credit requested. You\'ll see it below as it moves along.');
    }

    /** Text Messages: the hours routine texts may come in (their time). */
    public function textHours(Request $request): RedirectResponse
    {
        $data = $request->validate(TextHours::rules());
        [$message] = DB::transaction(fn () => $this->actions($request)->run('text-hours', $data));

        return redirect()->to(route('myaccount.profile').'#text-hours')->with('status', 'Saved: we\'ll only send routine texts '.TextHours::windowLabel($this->c($request)->fresh()).'.');
    }

    /** Usage alerts: on or off, the monthly kWh limit, and text or email. */
    public function usageAlerts(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        $data = $request->validate(['usage_alert_kwh' => ['required', 'integer', 'min:100', 'max:20000'], 'usage_alert_channel' => ['required', Rule::in(['sms', 'email'])]]);
        $c->update($data + ['usage_alert' => $request->boolean('usage_alert'), 'spike_alert' => $request->boolean('spike_alert'), 'weekly_usage_email' => $request->boolean('weekly_usage_email')]);

        return redirect()->to(route('myaccount.profile').'#usage-alerts')->with('status', $c->usage_alert ? 'Usage alerts on: we\'ll '.($data['usage_alert_channel'] === 'sms' ? 'text' : 'email').' you if you\'re on pace for more than '.number_format($data['usage_alert_kwh']).' kWh.' : 'Usage alerts off.');
    }

    /** Monthly budget: a dollar amount (blank turns it off). We tell them once a billing cycle when the next bill is on pace to go over. */
    public function budget(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        $amount = $request->validate(['budget_amount' => ['nullable', 'numeric', 'min:'.config('billing.budget.min'), 'max:'.config('billing.budget.max')]],
            ['budget_amount.min' => 'Pick a budget of at least $'.config('billing.budget.min').'.', 'budget_amount.max' => 'Pick a budget of up to $'.number_format(config('billing.budget.max')).'.'])['budget_amount'] ?? null;
        $c->update(['budget_amount' => $amount ? round((float) $amount) : null, 'budget_alerted_for' => null]);

        return redirect()->to(route('myaccount.profile').'#budget')->with('status', $amount ? 'Saved: we\'ll let you know if a bill is on pace to go over $'.number_format((float) $amount).'.' : 'Budget alerts are off.');
    }

    /** How We Contact You: text, email or both for each kind of message, and peak day alerts. */
    public function contactPrefs(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        $topics = array_keys(config('myaccount.contact_topics'));
        $data = $request->validate(['prefs' => ['nullable', 'array'], 'prefs.*' => ['nullable', Rule::in(array_keys(ContactPrefs::CHOICES))]]);
        $prefs = collect($data['prefs'] ?? [])->only($topics)->filter()->all();
        if (collect($prefs)->contains(fn ($v) => in_array($v, ['text', 'both'], true)) && ! CustomerReminders::textable($c)) {
            return redirect()->to(route('myaccount.profile').'#contact-prefs')->withErrors(['prefs' => 'We can\'t text '.($c->phone ?: 'you').': it\'s set as a landline. Change the phone type under Contact first, or pick Email.']);
        }
        $c->update(['contact_prefs' => $prefs ?: null, 'peak_alerts' => $request->boolean('peak_alerts')]);
        $c->notes()->create(['author' => 'Customer (MyAccount)', 'category' => 'Account', 'action' => 'Contact Preferences', 'priority' => 'Low',
            'body' => 'Contact preferences: '.(collect($prefs)->map(fn ($v, $k) => config('myaccount.contact_topics.'.$k.'.0').': '.ContactPrefs::CHOICES[$v])->implode('; ') ?: 'our usual way for everything').'. Peak day alerts '.($c->peak_alerts ? 'on' : 'off').'.']);

        return redirect()->to(route('myaccount.profile').'#contact-prefs')->with('status', 'Saved: we\'ll contact you the way you picked.');
    }

    /** Payment history PDF: bills and payments for the last 12 or 24 months, with on-time status. */
    /** Combined statement for everyone with more than one property */
    public function statement(Request $request): Response
    {
        $me = auth('customer')->user();
        abort_unless($me->properties()->count() > 1, 404);

        return response(CombinedStatementPdf::make($me), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="combined-statement-'.$me->account.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function paymentHistory(Request $request): Response
    {
        $c = $this->c($request);
        $months = (int) $request->query('months', 12) === 24 ? 24 : 12;

        return response(PaymentHistoryPdf::make($c, $months), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="payment-history-'.$c->account.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function password(Request $request): RedirectResponse
    {
        $c = $this->login($request);
        $data = $request->validate(['current_password' => ['required'], 'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed']]);
        if (! Hash::check($data['current_password'], $c->password)) {
            return back()->withErrors(['current_password' => 'Your current password isn\'t right.']);
        }
        $c->update(['password' => $data['password']]);

        return back()->with('status', 'Password changed.');
    }

    public function authorizedUser(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9 ()+.-]{10,}$/'],
            'relationship' => ['nullable', Rule::in(config('corral.authorized_relationships'))]], ['phone.regex' => 'Enter a phone number with area code.']);
        [$message] = $this->actions($request)->run('add-authorized-user', $data);

        return back()->with('status', $message);
    }

    public function removeAuthorizedUser(Request $request, int $index): RedirectResponse
    {
        $c = $this->c($request);
        $users = $c->authorized_users ?? [];
        abort_unless(isset($users[$index]), 404);
        $name = $users[$index]['name'];
        array_splice($users, $index, 1);
        $c->update(['authorized_users' => $users]);
        $c->notes()->create(['author' => 'MyAccount', 'category' => 'Contact', 'body' => 'Customer removed '.$name.' as an authorized user in My Account.']);

        return back()->with('status', $name.' removed.');
    }

    public function linkAccount(Request $request): RedirectResponse
    {
        $c = $this->login($request);
        $data = $request->validate(['account' => ['required', 'string', 'max:20'], 'zip' => ['required', 'digits:5']]);
        $other = Customer::where('account', $data['account'])->where('zip', $data['zip'])->whereRaw('lower(email) = ?', [strtolower($c->email)])->first();
        if (! $other || $other->is($c)) {
            return back()->withErrors(['account' => 'To link an account it must have the same email as this one.']);
        }
        $c->update(['linked_accounts' => array_values(array_unique([...($c->linked_accounts ?? []), $other->account]))]);

        return back()->with('status', 'Account '.$other->account.' linked.');
    }

    // ---------- Plan: current plan, renew, transfer service ----------

    public function plan(Request $request, Catalog $catalog): View
    {
        $c = $this->c($request)->load('plan');
        $offers = Renewals::offers($c, $catalog);   // Lando → Plan Groups "renew" (business: "business")

        $signed = $c->planTerms()->whereNotNull('signed_at')->whereIn('status', ['current', 'pending'])->latest('signed_at')->first();

        return view('frontend.myaccount.plan', ['c' => $c, 'term' => $c->planTerms()->where('status', 'current')->first(),
            'pending' => $c->planTerms()->where('status', 'pending')->with('plan')->first(), 'offers' => $offers,
            'toSign' => DocumentController::toSign($c)?->load('plan'), 'signed' => $signed,
            'signedFile' => $signed ? CustomerFile::where('customer_id', $c->id)->where('kind', 'contract')->where('path', 'like', '%/contract-'.$signed->id.'.pdf')->first() : null]);
    }

    public function renew(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        $data = $request->validate(['plan_id' => ['required', Rule::exists('plans', 'id')->where('active', true)], 'agree' => ['accepted']]);
        $plan = Plan::find($data['plan_id']);
        $current = $c->planTerms()->where('status', 'current')->first();
        $start = $current?->contract_end && $current->contract_end->isFuture() ? $current->contract_end->copy()->addDay() : today()->addDay();
        DB::transaction(function () use ($c, $plan, $start) {
            PlanTerm::where('customer_id', $c->id)->where('status', 'pending')->delete();
            PlanTerm::create(['customer_id' => $c->id, 'plan_id' => $plan->id, 'rate_class' => now()->format('Ymd').'_F_'.$plan->internal, 'status' => 'pending',
                'ordered_at' => now(), 'contract_start' => $start, 'contract_end' => $start->copy()->addMonths($plan->term), 'energy_charge' => 0, 'rate_2000' => 0]);
            WorkItem::create(['queue' => 'unapplied-plan-changes', 'customer_id' => $c->id, 'summary' => 'Renewal from My Account: '.$plan->internal]);
            $c->notes()->create(['author' => 'Customer (MyAccount)', 'category' => 'Order', 'action' => 'Renewal', 'priority' => 'Low',
                'body' => 'Renewed to '.$plan->name.' ('.$plan->internal.') in My Account, starting '.$start->toDateString().'.']);
        });

        return redirect()->route('myaccount.plan')->with('status', 'You\'re renewed on '.$plan->name.', starting '.$start->format('M j, Y').'.');
    }

    /**
     * Moving or stopping service: a 4-step wizard (what's changing, stop date, new address and start date, review).
     * Answers are kept in the session until they confirm.
     */
    public function transferForm(Request $request): View
    {
        $c = $this->c($request);
        $move = (array) $request->session()->get('move', []);
        $step = max(1, min(4, (int) $request->query('step', 1)));
        // Can't skip ahead past a step that isn't answered yet
        $step = match (true) {
            $step >= 2 && empty($move['kind']) => 1,
            $step >= 3 && empty($move['stop_date']) => 2,
            $step === 3 && $move['kind'] === 'stop' => 4,
            $step === 4 && $move['kind'] === 'move' && empty($move['street']) => 3,
            default => $step,
        };

        return view('frontend.myaccount.transfer', ['c' => $c, 'step' => $step, 'move' => $move,
            'utility' => ! empty($move['zip']) ? $this->utilityFor($move['zip']) : null]);
    }

    /** One step's answers; then the next step (or, on the last, the change itself). */
    public function transfer(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        $move = (array) $request->session()->get('move', []);
        $step = (int) $request->input('step', 1);

        if ($step === 1) {
            $move = ['kind' => $request->validate(['kind' => ['required', Rule::in(['move', 'stop'])]], ['kind.required' => 'Choose one.'])['kind']] + $move;
            $request->session()->put('move', $move);

            return redirect()->route('myaccount.transfer', ['step' => 2]);
        }
        if ($step === 2) {
            $in = $request->validate(['stop_date' => ['required', 'date', 'after:today', 'before:+90 days'],
                'leave_reason' => ['nullable', Rule::in(array_keys(config('corral.leave_reasons')))], 'leave_comment' => ['nullable', 'string', 'max:500']],
                ['stop_date.after' => 'Pick a day after today.', 'stop_date.before' => 'Pick a day within the next 90 days.']);
            $move['stop_date'] = $in['stop_date'];
            $move['leave_reason'] = $in['leave_reason'] ?? null;
            $move['leave_comment'] = $in['leave_comment'] ?? null;
            $request->session()->put('move', $move);

            return redirect()->route('myaccount.transfer', ['step' => ($move['kind'] ?? 'move') === 'move' ? 3 : 4]);
        }
        if ($step === 3) {
            $stop = Carbon::parse($move['stop_date'] ?? today()->addDay());
            $data = $request->validate([
                'street' => ['required', 'string', 'max:200'], 'unit' => ['nullable', 'string', 'max:20'], 'city' => ['required', 'string', 'max:100'],
                'zip' => ['required', 'digits:5', fn ($a, $v, $fail) => $this->utilityFor($v) ? null : $fail('We don\'t serve that ZIP yet. Choose "Stop service" in step 1 instead, and we\'ll close this account.')],
                'start_date' => ['required', 'date', 'after:today', 'after_or_equal:'.$stop->copy()->subDays(30)->toDateString(), 'before_or_equal:'.$stop->copy()->addDays(30)->toDateString()],
                'esiid' => ['nullable', 'regex:/^\d{17,22}$/'],
            ], ['start_date.after_or_equal' => 'Start within 30 days of your stop date.', 'start_date.before_or_equal' => 'Start within 30 days of your stop date.',
                'esiid.regex' => 'An ESIID is 17 to 22 digits (it\'s on a bill for that address). Leave it blank if you don\'t know it.']);
            $request->session()->put('move', $data + $move);

            return redirect()->route('myaccount.transfer', ['step' => 4]);
        }

        // Step 4: confirm
        $request->validate(['agree' => ['accepted']], ['agree.accepted' => 'Check the box to confirm.']);
        abort_if(empty($move['kind']) || empty($move['stop_date']) || ($move['kind'] === 'move' && empty($move['street'])), 422, 'Start again from step 1.');
        $actions = $this->actions($request);
        [$message] = DB::transaction(fn () => $move['kind'] === 'move'
            ? $actions->run('transfer-service', ['street' => trim($move['street'].(! empty($move['unit']) ? ' #'.$move['unit'] : '')), 'city' => $move['city'], 'zip' => $move['zip'],
                'esiid' => $move['esiid'] ?? null, 'date' => $move['start_date'], 'stop_date' => $move['stop_date']])
            : $actions->run('move-out', ['date' => $move['stop_date'], 'reason' => $move['leave_reason'] ?? null, 'comment' => $move['leave_comment'] ?? null]));
        $summary = $move['kind'] === 'move'
            ? 'Service at '.$c->address.' stops '.Carbon::parse($move['stop_date'])->format('n/j/Y').' and starts at '.$move['street'].', '.$move['city'].' '.$move['zip'].' on '.Carbon::parse($move['start_date'])->format('n/j/Y').'.'
            : 'Service at '.$c->address.' stops '.Carbon::parse($move['stop_date'])->format('n/j/Y').'. Your final bill comes after that.';
        // The email in the customer's language
        $said = $move['kind'] === 'move'
            ? CustomerText::get($c, 'move_summary_move', ['old' => $c->address, 'stop' => Carbon::parse($move['stop_date'])->format('n/j/Y'), 'new' => $move['street'].', '.$move['city'].' '.$move['zip'], 'start' => Carbon::parse($move['start_date'])->format('n/j/Y')])
            : CustomerText::get($c, 'move_summary_stop', ['old' => $c->address, 'stop' => Carbon::parse($move['stop_date'])->format('n/j/Y')]);
        $actions->alert('Email', 'Move confirmation', CustomerText::get($c, 'move_confirm', ['summary' => $said]));
        $request->session()->forget('move');

        return redirect()->route('myaccount.dashboard')->with('status', $summary.' We emailed you a confirmation.');
    }

    /** The utility (delivery company) for a ZIP we serve, or null. */
    private function utilityFor(string $zip): ?Market
    {
        $z = (int) $zip;

        return ZipRange::with('market')->where('zip_from', '<=', $z)->where('zip_to', '>=', $z)->first()?->market;
    }

    // ---------- Rewards, refer a friend, message center ----------

    public function rewards(Request $request): View
    {
        $c = $this->c($request);

        return view('frontend.myaccount.rewards', ['c' => $c, 'offers' => Rewards::offers(), 'history' => $c->starEntries()->latest()->limit(30)->get()]);
    }

    public function redeem(Request $request): RedirectResponse
    {
        $data = $request->validate(['offer' => ['required', 'integer', 'min:0']]);
        try {
            return back()->with('status', Rewards::redeem($this->c($request), (int) $data['offer']));
        } catch (RuntimeException $e) {
            return back()->withErrors(['offer' => $e->getMessage()]);
        }
    }

    public function refer(Request $request): View
    {
        $c = $this->c($request);

        $referrals = $c->referral_code ? Customer::where('referred_by', $c->referral_code)->get(['id', 'first_name', 'status', 'created_at']) : collect();

        return view('frontend.myaccount.refer', ['c' => $c, 'referrals' => $referrals,
            'paid' => ReferralPayout::where('referrer_id', $c->id)->whereIn('friend_id', $referrals->pluck('id'))->pluck('amount', 'friend_id')]);
    }

    public function messages(Request $request): View
    {
        return view('frontend.myaccount.messages', ['c' => $this->c($request), 'messages' => $this->c($request)->contactLogs()->limit(50)->get()]);
    }

    /**
     * One message: what it is about and what to do next, when it was sent, opened and clicked,
     * the full text (emails as the customer received them) and the bill or payment it is about.
     */
    public function message(Request $request, ContactLog $message): View
    {
        $c = $this->c($request);
        abort_unless($message->customer_id === $c->id, 404);
        $info = config('myaccount.messages.'.$message->template) ?? config('myaccount.messages._default');
        $template = $message->channel === 'Email' ? EmailTemplate::where('name', $message->template)->first() : null;
        $when = $message->sent_at ?? $message->created_at;
        $list = $c->contactLogs()->limit(50)->pluck('id')->values();
        $i = $list->search($message->id);

        return view('frontend.myaccount.message', ['c' => $c, 'm' => $message, 'info' => $info,
            'subject' => $template ? $template->renderSubject($c) : $message->template,
            'html' => $template ? $template->render($c) : null,
            'bill' => in_array($info['about'] ?? null, ['bill'], true) ? $c->bills()->where('billed_on', '<=', $when->copy()->addDays(3))->orderByDesc('billed_on')->first() : null,
            'payment' => ($info['about'] ?? null) === 'payment' ? $c->payments()->where('paid_on', '<=', $when->copy()->addDay())->orderByDesc('paid_on')->first() : null,
            'newer' => $i !== false && $i > 0 ? $list[$i - 1] : null, 'older' => $i !== false ? $list[$i + 1] ?? null : null,
        ]);
    }

    /** View PDF on View Bills: the bill as a PDF statement, opened in a new tab. */
    /** Why is my bill higher (or lower)? The real differences between this bill's charges and the last one's. */
    public function billWhy(Request $request, Bill $bill): View
    {
        abort_unless($bill->customer_id === $this->c($request)->id, 404);

        return view('frontend.myaccount.bill-why', ['c' => $this->c($request), 'x' => BillExplainer::explain($bill->load('customer.market', 'customer.plan')),
            'next' => Bill::where('customer_id', $bill->customer_id)->where('billed_on', '>', $bill->billed_on)->orderBy('billed_on')->first()]);
    }

    public function billPdf(Request $request, Bill $bill): Response
    {
        abort_unless($bill->customer_id === $this->c($request)->id, 404);

        return response(BillPdf::make($bill->load('customer.plan', 'customer.market')), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="bill-'.($bill->invoice ?: $bill->reference).'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    // ---------- QuickPay (no sign-in) ----------

    public function quickpay(Request $request): View
    {
        $c = null;
        if ($request->filled('account')) {
            $request->validate(['account' => ['required', 'string', 'max:20'], 'zip' => ['required', 'digits:5']]);
            $c = Customer::where('account', $request->query('account'))->where('zip', $request->query('zip'))->first();
        }

        return view('frontend.myaccount.quickpay', ['c' => $c, 'looked' => $request->filled('account')]);
    }
}
