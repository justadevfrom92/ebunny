<?php

namespace App\Http\Controllers\Backend\Caboose;

use App\Http\Controllers\Controller;
use App\Support\DepositInterest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Caboose → Deposit Interest: interest owed on deposits for a year; the billing system posts the credits. */
class DepositInterestController extends Controller
{
    private function year(Request $request): int
    {
        $request->validate(['year' => ['nullable', 'integer', 'min:2000', 'max:'.now()->year]]);

        return (int) $request->query('year', now()->subMonths(1)->year);
    }

    public function index(Request $request): View
    {
        $year = $this->year($request);
        $rows = DepositInterest::forYear($year);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('backend.caboose.deposit-interest', ['year' => $year, 'rate' => DepositInterest::rate($year), 'all' => $rows,
            'rows' => new LengthAwarePaginator($rows->forPage($page, 10)->values(), $rows->count(), 10, $page, ['path' => $request->url(), 'query' => $request->query()])]);
    }

    public function export(Request $request): StreamedResponse
    {
        $year = $this->year($request);
        $rows = DepositInterest::forYear($year);

        return response()->streamDownload(function () use ($rows, $year) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Account', 'Name', 'Year', 'Deposit', 'Days Held', 'Rate', 'Interest', 'Credited']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['customer']->account, $r['customer']->name, $year, number_format($r['deposit'], 2, '.', ''), $r['days'], DepositInterest::rate($year).'%',
                    number_format($r['amount'], 2, '.', ''), $r['credited']?->credited_at ? substr($r['credited']->credited_at, 0, 10) : '']);
            }
            fclose($out);
        }, 'deposit-interest-'.$year.'.csv', ['Content-Type' => 'text/csv']);
    }

    /** The billing system posted the credits: record them for the year (only full past years) */
    public function credited(Request $request): RedirectResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'min:2000', 'max:'.(now()->year - 1)]], ['year.max' => 'Only a full past year can be marked credited.'])['year'];
        $rate = DepositInterest::rate($year);
        $n = 0;
        foreach (DepositInterest::forYear($year)->whereNull('credited') as $r) {
            DB::table('deposit_interest')->insert(['customer_id' => $r['customer']->id, 'year' => $year, 'deposit' => $r['deposit'], 'rate' => $rate, 'days' => $r['days'], 'amount' => $r['amount'],
                'credited_at' => now(), 'credited_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            $r['customer']->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Payment', 'priority' => 'Low',
                'body' => 'Deposit interest for '.$year.': $'.number_format($r['amount'], 2).' ('.$rate.'% on $'.number_format($r['deposit'], 2).' for '.$r['days'].' days) credited.']);
            $n++;
        }

        return back()->with('status', $n ? $n.' '.str('account')->plural($n).' marked credited for '.$year.'.' : 'Nothing left to mark for '.$year.'.');
    }
}
