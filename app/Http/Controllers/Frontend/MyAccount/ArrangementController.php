<?php

namespace App\Http\Controllers\Frontend\MyAccount;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PaymentPlan;
use App\Support\SelfArrangement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** My Account → Payment Arrangement: split a past-due balance into installments (App\Support\SelfArrangement). */
class ArrangementController extends Controller
{
    private function c(Request $request): Customer
    {
        $login = $request->user('customer');
        $id = $request->session()->get('ma_property');

        return $id && $id !== $login->id ? ($login->properties()->firstWhere('id', $id) ?? $login) : $login;
    }

    public function show(Request $request): View
    {
        $c = $this->c($request);

        return view('frontend.myaccount.arrangement', ['c' => $c, 'why' => SelfArrangement::whyNot($c), 'options' => SelfArrangement::options($c), 'first' => SelfArrangement::firstDue(),
            'plan' => PaymentPlan::with('installments')->where('customer_id', $c->id)->where('status', 'active')->latest('id')->first()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        if ($why = SelfArrangement::whyNot($c)) {
            return back()->withErrors(['installments' => $why]);
        }
        $data = $request->validate(['installments' => ['required', 'integer', Rule::in(array_keys(SelfArrangement::options($c)))], 'agree' => ['accepted']],
            ['agree.accepted' => 'Check the box to agree to the payment schedule.']);
        DB::transaction(fn () => SelfArrangement::start($c, (int) $data['installments']));

        return redirect()->route('myaccount.arrangement')->with('status', 'Your payment arrangement is set up. Your first payment is due '.SelfArrangement::firstDue()->format('M j, Y').'.');
    }
}
