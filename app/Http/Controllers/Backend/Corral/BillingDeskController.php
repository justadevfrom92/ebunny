<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\AccountView;
use App\Models\Customer;
use App\Models\FeeAnswer;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\User;
use App\Support\Hardship;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Corral: Fee Answers (what to tell a customer about a fee), Failed Payments to follow up on, and ending a hardship hold. */
class BillingDeskController extends Controller
{
    // ---------- Fee Answers ----------

    public function feeAnswers(Request $request): View
    {
        $answers = FeeAnswer::with('user')->orderBy('fee')->get();
        // Charges on accounts in the last year with no answer yet, so the list can be filled in
        $missing = LedgerEntry::where('kind', 'debit')->where('created_at', '>=', now()->subYear())->selectRaw('description, count(*) n')->groupBy('description')->orderByDesc('n')->get()
            ->reject(fn ($r) => FeeAnswer::match((string) $r->description, $answers))->values();

        return view('backend.corral.fee-answers', ['answers' => $answers, 'missing' => $missing,
            'edit' => $request->filled('edit') ? $answers->firstWhere('id', $request->integer('edit')) : null, 'prefill' => $request->query('fee')]);
    }

    public function storeFeeAnswer(Request $request, ?FeeAnswer $answer = null): RedirectResponse
    {
        $data = $request->validate(['fee' => ['required', 'string', 'max:80'], 'answer' => ['required', 'string', 'max:2000']]);
        $answer?->exists ? $answer->update($data) : $answer = FeeAnswer::create($data + ['user_id' => $request->user()->id]);

        return redirect()->route('corral.fee-answers')->with('status', 'Answer for “'.$answer->fee.'” saved.');
    }

    public function destroyFeeAnswer(FeeAnswer $answer): RedirectResponse
    {
        $answer->delete();

        return redirect()->route('corral.fee-answers')->with('status', 'Answer removed.');
    }

    // ---------- Failed Payments ----------

    public const SHOW = ['open' => 'To follow up', 'done' => 'Followed up'];

    /** Each account's latest payment, when it failed in the last 30 days and nothing went through after it */
    public function failedPayments(Request $request): View
    {
        $show = array_key_exists((string) $request->query('show'), self::SHOW) ? $request->query('show') : 'open';
        $latest = Payment::selectRaw('max(id)')->groupBy('customer_id');
        $q = Payment::with(['customer', 'paymentMethod', 'followedUpBy'])->whereIn('id', $latest)->where('status', 'Failed')->where('created_at', '>=', now()->subDays(30))
            ->when($show === 'open', fn ($w) => $w->whereNull('followed_up_at'), fn ($w) => $w->whereNotNull('followed_up_at'));
        $counts = collect(self::SHOW)->map(fn ($l, $k) => Payment::whereIn('id', $latest)->where('status', 'Failed')->where('created_at', '>=', now()->subDays(30))
            ->when($k === 'open', fn ($w) => $w->whereNull('followed_up_at'), fn ($w) => $w->whereNotNull('followed_up_at'))->count());

        return view('backend.corral.failed-payments', ['show' => $show, 'counts' => $counts, 'payments' => $q->latest('id')->paginate(10)->withQueryString(),
            'inARow' => fn (Payment $p) => self::inARow($p)]);
    }

    /** How many of the account's payments failed in a row, ending with this one */
    public static function inARow(Payment $p): int
    {
        $n = 0;
        foreach (Payment::where('customer_id', $p->customer_id)->where('id', '<=', $p->id)->orderByDesc('id')->limit(10)->pluck('status') as $s) {
            if ($s !== 'Failed') {
                break;
            }
            $n++;
        }

        return $n;
    }

    public function followUp(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']]);
        $payment->forceFill(['followed_up_at' => now(), 'followed_up_by' => $request->user()->id])->save();
        $payment->customer?->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Billing', 'action' => 'Failed Payment Follow-up', 'priority' => 'Normal',
            'body' => 'Followed up on the failed $'.number_format((float) $payment->amount, 2).' payment from '.$payment->paid_on->format('n/j/Y').'.'.(! empty($data['note']) ? ' '.$data['note'] : '')]);

        return back()->with('status', 'Marked as followed up; a note was added to account '.$payment->customer?->account.'.');
    }

    // ---------- Coworker account views (Leads) ----------

    public function coworkerViews(Request $request): View
    {
        abort_unless($request->user()->isLead(), 403);

        return view('backend.corral.coworker-views', ['views' => AccountView::with(['customer', 'user', 'coworker'])->whereNotNull('coworker_id')->latest('id')->paginate(10),
            'linked' => User::where('active', true)->whereNotNull('customer_account')->orderBy('name')->get()]);
    }

    // ---------- Hardship hold ----------

    public function endHardship(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($request->user()->isLead(), 403);
        if (Hardship::active($customer)) {
            $customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Billing', 'action' => 'Hardship Hold', 'priority' => 'Normal',
                'body' => 'Hardship hold ('.Hardship::REASONS[$customer->hardship_reason].') ended early. Past-due steps start again.']);
            $customer->forceFill(['hardship_until' => today()->subDay()])->save();
        }

        return redirect()->to(route('corral.customers.show', $customer).'#hardship')->with('status', 'Hardship hold ended.');
    }
}
