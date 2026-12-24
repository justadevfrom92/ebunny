<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\PaymentPlan;
use App\Models\PaymentPlanInstallment;
use App\Support\PaymentPlans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Corral → Payment Plans: payment arrangements and deferred payment plans, with paid, due and missed installments. */
class PaymentPlanController extends Controller
{
    public function index(Request $request): View
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(array_keys(PaymentPlan::STATUSES))]]);
        $plans = PaymentPlan::with(['customer', 'installments', 'user'])->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(10)->withQueryString();

        return view('backend.corral.payment-plans.index', ['plans' => $plans, 'f' => $f,
            'counts' => PaymentPlan::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')]);
    }

    public function show(PaymentPlan $plan): View
    {
        return view('backend.corral.payment-plans.show', ['plan' => $plan->load(['customer', 'installments', 'user'])]);
    }

    /** Mark an installment paid by hand (paid some other way than a payment on the account). */
    public function markPaid(Request $request, PaymentPlanInstallment $installment): RedirectResponse
    {
        abort_if($installment->paid_at, 404);
        $installment->update(['paid_at' => now()]);
        $plan = $installment->plan->load('installments', 'customer');
        PaymentPlans::settle($plan);
        $plan->customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Billing',
            'body' => $plan->kind.' #'.$plan->id.': installment '.$installment->number.' of $'.number_format((float) $installment->amount, 2).' marked paid.']);

        return back()->with('status', 'Installment '.$installment->number.' marked paid.');
    }
}
