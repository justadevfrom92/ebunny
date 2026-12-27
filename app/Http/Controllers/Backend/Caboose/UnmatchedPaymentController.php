<?php

namespace App\Http\Controllers\Backend\Caboose;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\UnmatchedPayment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Caboose → Unmatched Payments: money that came in without an account, until it's put on one or sent back. */
class UnmatchedPaymentController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['status' => ['nullable', Rule::in(array_keys(UnmatchedPayment::STATUSES))]]);
        $status = $request->query('status', 'open');

        return view('backend.caboose.unmatched', ['status' => $status,
            'rows' => UnmatchedPayment::with(['customer', 'resolver'])->where('status', $status)->orderBy('received_on')->orderBy('id')->paginate(10)->withQueryString(),
            'counts' => UnmatchedPayment::selectRaw('status, count(*) n, sum(amount) total')->groupBy('status')->get()->keyBy('status')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['received_on' => ['required', 'date', 'before_or_equal:today'], 'amount' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'method' => ['required', Rule::in(UnmatchedPayment::METHODS)], 'reference' => ['nullable', 'string', 'max:80'], 'payer' => ['nullable', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:300']]);
        $p = UnmatchedPayment::create($data + ['created_by' => $request->user()->id]);

        return back()->with('status', 'Unmatched payment #'.$p->id.' added.');
    }

    /** Put it on an account (posts the payment like Caboose → Payments), or mark it sent back */
    public function resolve(Request $request, UnmatchedPayment $payment): RedirectResponse
    {
        abort_unless($payment->status === 'open', 404);
        $data = $request->validate(['do' => ['required', Rule::in(['apply', 'return'])], 'account' => ['required_if:do,apply', 'nullable', 'exists:customers,account'],
            'note' => ['required_if:do,return', 'nullable', 'string', 'max:300']], ['account.exists' => 'There\'s no account with that number.', 'note.required_if' => 'Say how it was sent back.']);
        $u = $request->user();
        if ($data['do'] === 'return') {
            $payment->update(['status' => 'returned', 'note' => $data['note'], 'resolved_by' => $u->id, 'resolved_at' => now()]);

            return back()->with('status', 'Unmatched payment #'.$payment->id.' marked sent back.');
        }
        $c = Customer::where('account', $data['account'])->firstOrFail();
        DB::transaction(function () use ($payment, $c, $u) {
            $pay = Payment::create(['customer_id' => $c->id, 'reference' => 'UNM-'.strtoupper(Str::random(8)), 'paid_on' => $payment->received_on, 'paid_time' => now()->format('H:i:s'),
                'amount' => $payment->amount, 'method' => $payment->method, 'source' => 'Unmatched', 'kind' => 'Balance Payment', 'status' => 'Success', 'confirmation' => $payment->reference]);
            $c->decrement('balance', $payment->amount);
            $payment->update(['status' => 'applied', 'customer_id' => $c->id, 'payment_id' => $pay->id, 'resolved_by' => $u->id, 'resolved_at' => now()]);
            $c->notes()->create(['user_id' => $u->id, 'author' => $u->name, 'category' => 'Payment', 'action' => 'Payment Made', 'priority' => 'Low',
                'body' => 'Unmatched payment #'.$payment->id.' of $'.number_format($payment->amount, 2).' ('.$payment->method.($payment->reference ? ' #'.$payment->reference : '').', received '.$payment->received_on->format('n/j/Y').') put on this account.']);
        });

        return back()->with('status', 'Unmatched payment #'.$payment->id.' put on account '.$c->account.'.');
    }
}
