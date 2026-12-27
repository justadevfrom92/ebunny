<?php

namespace App\Http\Controllers\Backend\Caboose;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\LateFees;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Caboose → Late Fee Preview: who gets a late fee on a day, and skipping it for one account (with a reason). */
class LateFeeController extends Controller
{
    private function day(Request $request): Carbon
    {
        $request->validate(['day' => ['nullable', 'date']]);

        return $request->filled('day') ? Carbon::parse($request->query('day'))->startOfDay() : today('America/Chicago')->addDay();
    }

    public function index(Request $request): View
    {
        $day = $this->day($request);
        $rows = LateFees::preview($day);
        $show = $request->query('show') === 'covered' ? $rows->whereNotNull('covered') : $rows->whereNull('covered');
        $page = LengthAwarePaginator::resolveCurrentPage();
        $p = new LengthAwarePaginator($show->forPage($page, 10)->values(), $show->count(), 10, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('backend.caboose.late-fees', ['day' => $day, 'due' => LateFees::dueDateFor($day), 'p' => $p, 'all' => $rows,
            'charged' => $rows->whereNull('covered'), 'covered' => $rows->whereNotNull('covered')]);
    }

    public function skip(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['due_on' => ['required', 'date'], 'reason' => ['required', 'string', 'max:300']]);
        $due = Carbon::parse($data['due_on'])->toDateString();
        if ($customer->due_date?->toDateString() !== $due) {
            throw ValidationException::withMessages(['due_on' => 'Account '.$customer->account.' isn\'t due on '.Carbon::parse($due)->format('n/j/Y').' any more. Refresh the list.']);
        }
        DB::table('late_fee_skips')->updateOrInsert(['customer_id' => $customer->id, 'due_on' => $due], ['user_id' => $request->user()->id, 'reason' => $data['reason'], 'created_at' => now()]);
        $customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Billing',
            'body' => 'Late fee skipped for the '.Carbon::parse($due)->format('n/j/Y').' due date: '.$data['reason']]);

        return back()->with('status', 'Late fee skipped for account '.$customer->account.'.');
    }

    /** The skips for one fee day as CSV, for the billing system that posts late fees */
    public function export(Request $request): StreamedResponse
    {
        $due = LateFees::dueDateFor($this->day($request));
        $rows = DB::table('late_fee_skips')->join('customers', 'customers.id', '=', 'late_fee_skips.customer_id')->leftJoin('users', 'users.id', '=', 'late_fee_skips.user_id')
            ->whereDate('due_on', $due)->orderBy('customers.account')->get(['customers.account', 'late_fee_skips.due_on', 'late_fee_skips.reason', 'users.name as by', 'late_fee_skips.created_at']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Account', 'Due date', 'Reason', 'Skipped by', 'Skipped at']);
            foreach ($rows as $r) {
                fputcsv($out, [$r->account, $r->due_on, $r->reason, $r->by, $r->created_at]);
            }
            fclose($out);
        }, 'late-fee-skips-'.$due->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }
}
