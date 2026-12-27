<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\AccountView;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Account privacy: sensitive details shown only on click (logged), a reason before opening a flagged
 * account (config corral.open_reason_flags), and the caller check before changes (config corral.caller_check).
 */
class PrivacyController extends Controller
{
    /** Details hidden until clicked: field => how to read it */
    public const FIELDS = ['ssn' => 'Last 4 of SSN'];

    /** Show a hidden detail and log who looked */
    public function reveal(Request $request, Customer $customer, string $field): JsonResponse
    {
        abort_unless(isset(self::FIELDS[$field]), 404);
        DB::table('sensitive_reveals')->insert(['customer_id' => $customer->id, 'user_id' => $request->user()->id, 'field' => $field, 'ip' => $request->ip(), 'created_at' => now()]);
        $value = match ($field) {
            'ssn' => $customer->ssn_last4 ? '***-**-'.$customer->ssn_last4 : '—',
        };

        return response()->json(['value' => $value]);
    }

    /** Flags that need a reason before the account opens; empty when this account has none */
    public static function reasonFlags(Customer $c): array
    {
        $flags = config('corral.open_reason_flags');

        return $flags ? $c->flags()->whereIn('flag', $flags)->pluck('flag')->all() : [];
    }

    /** True when this person still needs to give a reason to open this account (one reason covers the same visit) */
    public static function needsReason(Request $request, Customer $c): bool
    {
        return self::reasonFlags($c) && ! AccountView::where('customer_id', $c->id)->where('user_id', $request->user()?->id)->whereNotNull('reason')
            ->where('created_at', '>=', now()->subMinutes(AccountView::SAME_VISIT_MINUTES))->exists();
    }

    public function reasonForm(Request $request, Customer $customer): View
    {
        return view('backend.corral.account.open-reason', ['c' => $customer, 'flags' => self::reasonFlags($customer)]);
    }

    public function giveReason(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['why' => ['required', 'string', 'max:300']]);
        AccountView::create(['customer_id' => $customer->id, 'user_id' => $request->user()->id, 'impersonator_id' => $request->session()->get('impersonator_id'),
            'ip' => $request->ip(), 'reason' => $data['why'], 'created_at' => now()]);

        return redirect()->route('corral.customers.show', $customer);
    }

    /** Records hold (Leads): keeps the account's records from cleanup or removal, e.g. for a complaint or legal matter */
    public function recordsHold(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($request->user()->isLead(), 403);
        if ($customer->records_hold_at) {
            $customer->forceFill(['records_hold_at' => null, 'records_hold_by' => null, 'records_hold_reason' => null])->save();
            $customer->notes()->create(['body' => 'Records hold lifted.', 'author' => $request->user()->name]);

            return redirect()->to(route('corral.customers.show', $customer).'#records-hold')->with('status', 'Records hold lifted.');
        }
        $data = $request->validate(['hold_reason' => ['required', 'string', 'max:300']]);
        $customer->forceFill(['records_hold_at' => now(), 'records_hold_by' => $request->user()->id, 'records_hold_reason' => $data['hold_reason']])->save();
        $customer->notes()->create(['body' => 'Records hold placed: '.$data['hold_reason'], 'author' => $request->user()->name]);

        return redirect()->to(route('corral.customers.show', $customer).'#records-hold')->with('status', 'Records hold placed. This account is kept out of cleanup until the hold is lifted.');
    }

    /** The caller check passed by this person on this account within the window, if any */
    public static function passedCheck(Request $request, Customer $c): ?object
    {
        return DB::table('caller_checks')->where('customer_id', $c->id)->where('user_id', $request->user()?->id)
            ->where('created_at', '>=', now()->subMinutes((int) config('corral.caller_check.minutes')))->latest('id')->first();
    }

    /** Whether this person must pass a caller check before changing this account (config corral.caller_check.roles) */
    public static function checkRequired(Request $request, Customer $c): bool
    {
        return in_array($request->user()?->role?->name, config('corral.caller_check.roles'), true) && ! self::passedCheck($request, $c);
    }

    public function check(Request $request, Customer $customer): RedirectResponse
    {
        $checks = config('corral.caller_check.checks');
        $data = $request->validate(['caller' => ['required', 'string', 'max:120'], 'checks' => ['array'], 'checks.*' => ['in:'.implode(',', array_keys($checks))]]);
        $passed = count(array_unique($data['checks'] ?? []));
        if ($passed < (int) config('corral.caller_check.min')) {
            return back()->withErrors(['checks' => 'The caller matched '.$passed.' of the '.config('corral.caller_check.min').' details needed. Don\'t make changes; offer to send a code to the phone or email on file.'], 'caller')->withInput();
        }
        DB::table('caller_checks')->insert(['customer_id' => $customer->id, 'user_id' => $request->user()->id, 'caller' => $data['caller'],
            'checks' => json_encode(array_values(array_unique($data['checks']))), 'created_at' => now()]);

        return redirect()->to(route('corral.customers.show', $customer).'#caller-check')->with('status', 'Caller checked: '.$data['caller'].'. Good for '.config('corral.caller_check.minutes').' minutes.');
    }
}
