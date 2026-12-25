<?php

namespace App\Http\Controllers\Backend\Caboose;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\ExportLog;
use App\Models\Refund;
use App\Support\BadDebt;
use App\Support\DepositRefunds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Caboose → Bad Debt (write-offs and collections) and deposit refunds from Deposits. Deciding needs the Refunds right. */
class BadDebtController extends Controller
{
    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['queue', 'collections', 'written-off'], true) ? $request->query('tab') : 'queue';
        $list = match ($tab) {
            'collections' => Customer::whereNotNull('collections_at')->orderByDesc('collections_at'),
            'written-off' => Customer::whereNotNull('written_off_at')->orderByDesc('written_off_at'),
            default => BadDebt::queue()->orderByDesc('balance'),
        };

        return view('backend.caboose.bad-debt', ['tab' => $tab, 'rows' => $list->paginate(10)->withQueryString(),
            'counts' => ['queue' => BadDebt::queue()->count(), 'collections' => Customer::whereNotNull('collections_at')->count(), 'written-off' => Customer::whereNotNull('written_off_at')->count()],
            'owed' => (float) BadDebt::queue()->sum('balance'), 'unsent' => Customer::whereNotNull('collections_at')->whereNull('collections_exported_at')->count()]);
    }

    public function decide(Request $request): RedirectResponse
    {
        Gate::authorize('refunds');
        $data = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer'], 'do' => ['required', 'in:write-off,collections'],
            'reason' => ['required_if:do,write-off', 'nullable', 'string', 'max:200']], ['ids.required' => 'Pick at least one account.', 'reason.required_if' => 'Say why it\'s being written off.']);
        $customers = BadDebt::queue()->whereIn('id', $data['ids'])->get();
        $total = 0;
        foreach ($customers as $c) {
            $total += $c->balance;
            $data['do'] === 'write-off' ? BadDebt::writeOff($c, $request->user(), $data['reason']) : BadDebt::toCollections($c, $request->user());
        }

        return back()->with('status', ($data['do'] === 'write-off' ? 'Wrote off ' : 'Sent to collections: ').$customers->count().' '.($customers->count() === 1 ? 'account' : 'accounts').', $'.number_format($total, 2).'.');
    }

    /** The collections file; marks the accounts as sent in a file */
    public function file(Request $request): Response
    {
        Gate::authorize('refunds');
        $all = $request->boolean('all');
        [$csv, $rows] = BadDebt::csv($all);
        $name = 'collections-'.now()->format('Y-m-d').'.csv';
        DB::transaction(function () use ($rows, $request, $name, $csv) {
            Customer::whereIn('id', $rows->pluck('id'))->whereNull('collections_exported_at')->update(['collections_exported_at' => now()]);
            ExportLog::create(['user_id' => $request->user()->id, 'file' => $name, 'type' => 'csv', 'bytes' => strlen($csv), 'route' => 'caboose.bad-debt.file', 'url' => $request->fullUrl(), 'ip' => $request->ip(), 'created_at' => now()]);
        });

        return response($csv, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }

    /** Deposits → Request Refund for a deposit that's earned it */
    public function depositRefund(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless(DepositRefunds::eligible($customer) && ! DepositRefunds::open($customer), 422, 'This deposit isn\'t ready for a refund.');
        $refund = Refund::create(['customer_id' => $customer->id, 'requested_by' => $request->user()->id, 'kind' => 'deposit', 'amount' => $customer->deposit_held, 'method' => 'Check',
            'reason' => 'Deposit refund: '.DepositRefunds::onTime($customer).' bills in a row paid on time']);
        $refund->notifyApprovers();

        return redirect()->route('caboose.refunds.show', $refund)->with('status', 'Deposit refund requested for account '.$customer->account.'.');
    }
}
