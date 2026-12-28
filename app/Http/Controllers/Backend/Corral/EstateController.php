<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerEstate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The account holder passed away: who handles the estate, where the final bill and letters go, and marketing stops
 * (Corral → Estate Accounts; set on the account page). Death certificates and letters go in the account's files.
 */
class EstateController extends Controller
{
    public function index(): View
    {
        return view('backend.corral.estates', ['rows' => CustomerEstate::with(['customer', 'creator'])->latest()->paginate(10)]);
    }

    public function save(Request $request, Customer $customer): RedirectResponse
    {
        $d = $request->validate([
            'passed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'contact_name' => ['required', 'string', 'max:150'],
            'relation' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 ()+.-]{7,30}$/'],
            'email' => ['nullable', 'email', 'max:200'],
            'mail_to' => ['required', 'string', 'max:300'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], ['mail_to.required' => 'Enter where the final bill and letters should be mailed.', 'phone.regex' => 'Enter a phone number.']);
        $new = ! $customer->estate;
        $customer->estate()->updateOrCreate([], $d + ($new ? ['created_by' => $request->user()->id] : []));
        // No marketing to an estate; bills and service letters still go out, to the estate contact
        $customer->update(['marketing_opt_in' => false]);
        if (! $customer->flags()->where('flag', 'Deceased')->whereNull('removed_at')->exists()) {
            $customer->flags()->create(['flag' => 'Deceased', 'user_id' => $request->user()->id, 'author' => $request->user()->name]);
        }
        $customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Account', 'action' => $new ? 'Estate Contact Added' : 'Estate Contact Updated',
            'priority' => 'High', 'body' => 'Account holder passed away'.(! empty($d['passed_on']) ? ' on '.date('n/j/Y', strtotime($d['passed_on'])) : '').'. Estate contact: '.$d['contact_name']
                .(! empty($d['relation']) ? ' ('.$d['relation'].')' : '').'. Final bill and letters go to: '.$d['mail_to'].'. Marketing stopped.']);

        return back()->with('status', 'Estate contact saved. Marketing is stopped and the final bill goes to '.$d['mail_to'].'.');
    }

    public function destroy(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($request->user()->isLead() || $request->user()->can('configure'), 403);
        $customer->estate?->delete();
        $customer->flags()->where('flag', 'Deceased')->whereNull('removed_at')->update(['removed_at' => now()]);
        $customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Account', 'action' => 'Estate Contact Removed', 'priority' => 'Normal',
            'body' => 'Estate details removed (entered by mistake). Marketing stays off until the customer turns it back on.']);

        return back()->with('status', 'Estate details removed.');
    }
}
