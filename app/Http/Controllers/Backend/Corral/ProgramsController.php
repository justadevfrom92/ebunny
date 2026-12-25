<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\CommissionPayment;
use App\Models\ContractLetter;
use App\Models\CrmPartner;
use App\Models\Customer;
use App\Models\CustomerFlag;
use App\Models\PlanTerm;
use App\Support\ClosingChecklist;
use App\Support\Commissions;
use App\Support\ContractLetters;
use App\Support\Renewals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Corral: Closing Accounts, Contract Letters, Critical Care, and CRM → Commissions. */
class ProgramsController extends Controller
{
    // ---------- Closing Accounts ----------

    public function closing(Request $request): View
    {
        $days = in_array((int) $request->query('days'), [30, 90, 365], true) ? (int) $request->query('days') : 90;
        $show = $request->query('show') === 'all' ? 'all' : 'open';
        $rows = Customer::whereNotNull('closed_on')->where('closed_on', '>=', today()->subDays($days))->orderByDesc('closed_on')->get()
            ->map(fn ($c) => ['c' => $c, 'items' => ClosingChecklist::check($c)])
            ->map(fn ($r) => $r + ['done' => collect($r['items'])->where('done', true)->count(), 'total' => count($r['items'])]);
        $open = $rows->filter(fn ($r) => $r['done'] < $r['total']);

        return view('backend.corral.closing', ['rows' => ($show === 'open' ? $open : $rows)->values(), 'days' => $days, 'show' => $show,
            'counts' => ['all' => $rows->count(), 'open' => $open->count()]]);
    }

    /** Mark a checklist item done by hand, or take the mark back */
    public function closingMark(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['item' => ['required', Rule::in(array_keys(ClosingChecklist::ITEMS + config('corral.closing_manual')))], 'undo' => ['nullable', 'boolean']]);
        $marks = $customer->closing_checks ?? [];
        $label = (ClosingChecklist::ITEMS + config('corral.closing_manual'))[$data['item']];
        if ($request->boolean('undo')) {
            unset($marks[$data['item']]);
        } else {
            $marks[$data['item']] = ['by' => $request->user()->name, 'at' => now()->toIso8601String()];
        }
        $customer->forceFill(['closing_checks' => $marks ?: null])->save();
        $customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Account',
            'body' => 'Closing checklist: "'.$label.'" '.($request->boolean('undo') ? 'unmarked.' : 'marked done.')]);

        return redirect(route('corral.customers.show', $customer).'#closing')->with('status', 'Closing checklist updated.');
    }

    // ---------- Contract Letters ----------

    public function letters(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['due', 'printed', 'mailed'], true) ? $request->query('tab') : 'due';
        $q = match ($tab) {
            'due' => ContractLetters::due()->orderBy('contract_end'),
            'printed' => ContractLetter::with(['customer', 'term.plan', 'printer'])->whereNull('mailed_at')->latest('printed_at'),
            'mailed' => ContractLetter::with(['customer', 'term.plan', 'mailer'])->whereNotNull('mailed_at')->latest('mailed_at'),
        };

        return view('backend.corral.contract-letters', ['tab' => $tab, 'rows' => $q->paginate(10)->withQueryString(),
            'counts' => ['due' => ContractLetters::due()->count(), 'printed' => ContractLetter::whereNull('mailed_at')->count()]]);
    }

    /** Print the picked letters (one per page). Each becomes "printed, not mailed". */
    public function printLetters(Request $request): View
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']]);
        // From To Print the ids are plan terms; Print Again sends letter ids
        $terms = $request->boolean('reprint')
            ? PlanTerm::with(['customer', 'plan'])->whereIn('id', ContractLetter::whereIn('id', $data['ids'])->pluck('plan_term_id'))->get()
            : ContractLetters::due()->whereIn('id', $data['ids'])->get();
        $terms = $terms->sortBy('contract_end')->values();
        foreach ($terms as $t) {
            ContractLetter::updateOrCreate(['plan_term_id' => $t->id], ['customer_id' => $t->customer_id, 'printed_at' => now(), 'printed_by' => $request->user()->id]);
        }

        return view('backend.corral.contract-letter-print', ['terms' => $terms, 'offers' => $terms->mapWithKeys(fn ($t) => [$t->id => Renewals::offers($t->customer)->sortBy('price')->first()])]);
    }

    public function mailLetters(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']]);
        $letters = ContractLetter::with('customer')->whereIn('id', $data['ids'])->whereNull('mailed_at')->get();
        foreach ($letters as $l) {
            $l->update(['mailed_at' => now(), 'mailed_by' => $request->user()->id]);
            $l->customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Contact', 'body' => 'Contract end letter mailed.']);
        }

        return redirect()->route('corral.contract-letters', ['tab' => 'printed'])->with('status', $letters->count().' '.str('letter')->plural($letters->count()).' marked mailed.');
    }

    // ---------- Critical Care ----------

    public function criticalCare(Request $request): View
    {
        $flags = CustomerFlag::with('customer')->where('flag', config('corral.critical_care.flag'))->whereNull('removed_at')
            ->orderByRaw('expires_on is null desc')->orderBy('expires_on')->paginate(10)->withQueryString();
        $base = CustomerFlag::where('flag', config('corral.critical_care.flag'))->whereNull('removed_at');

        return view('backend.corral.critical-care', ['flags' => $flags, 'counts' => [
            'all' => (clone $base)->count(), 'none' => (clone $base)->whereNull('expires_on')->count(),
            'soon' => (clone $base)->whereBetween('expires_on', [today(), today()->addDays(config('corral.critical_care.remind_days'))])->count(),
            'expired' => (clone $base)->where('expires_on', '<', today())->count()]]);
    }

    /** A new certification came in: set the new end date */
    public function renewCriticalCare(Request $request, CustomerFlag $flag): RedirectResponse
    {
        abort_unless($flag->flag === config('corral.critical_care.flag'), 404);
        $data = $request->validate(['expires_on' => ['required', 'date', 'after:today']]);
        $flag->update(['expires_on' => $data['expires_on'], 'reminded_on' => null, 'expiry_noticed_at' => null]);
        $flag->customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Account',
            'body' => 'Critical care renewed: certified until '.Carbon::parse($data['expires_on'])->format('n/j/Y').'.']);

        return back()->with('status', 'Critical care renewed for '.$flag->customer->account.'.');
    }

    // ---------- Commissions ----------

    public function commissions(Request $request): View
    {
        $months = collect(range(1, 12))->map(fn ($i) => today()->startOfMonth()->subMonths($i));
        $month = $months->first(fn ($m) => $m->format('Y-m') === $request->query('month')) ?? $months->first();
        $rows = Commissions::month($month);
        $open = $request->query('partner') ? $rows->first(fn ($r) => $r['partner']->id === (int) $request->query('partner')) : null;

        return view('backend.corral.crm.commissions', ['months' => $months, 'month' => $month, 'rows' => $rows, 'open' => $open]);
    }

    public function payCommission(Request $request, CrmPartner $partner): RedirectResponse
    {
        Gate::authorize('refunds');
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'reference' => ['nullable', 'string', 'max:60']]);
        $row = Commissions::month(Carbon::createFromFormat('Y-m', $data['month'])->startOfMonth())->first(fn ($r) => $r['partner']->id === $partner->id);
        abort_unless($row && ! $row['paid'] && $row['amount'] > 0, 422, 'Nothing to pay for that month.');
        CommissionPayment::create(['crm_partner_id' => $partner->id, 'month' => $data['month'], 'accounts' => $row['accounts']->count(), 'kwh' => $row['kwh'],
            'revenue' => $row['revenue'], 'amount' => $row['amount'], 'reference' => $data['reference'] ?? null, 'paid_by' => $request->user()->id]);

        return back()->with('status', $partner->name.' marked paid $'.number_format($row['amount'], 2).' for '.Carbon::createFromFormat('Y-m', $data['month'])->format('F Y').'.');
    }
}
