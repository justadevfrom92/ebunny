<?php

namespace App\Http\Controllers\Backend\Caboose;

use App\Http\Controllers\Controller;
use App\Models\ExportLog;
use App\Models\User;
use App\Support\Export;
use App\Support\MoneyAudit;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/** Caboose → Money Audit: every money change by staff, filtered by person, kind and dates; download as CSV */
class MoneyAuditController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['staff' => ['nullable', 'integer'], 'kind' => ['nullable', 'in:'.implode(',', array_keys(MoneyAudit::KINDS))],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'download' => ['nullable']]);
        $from = Carbon::parse($f['from'] ?? today()->subDays(30));
        $to = Carbon::parse($f['to'] ?? today());
        $rows = MoneyAudit::rows($from, $to, $f['staff'] ?? null, $f['kind'] ?? null);
        if ($request->boolean('download')) {
            $csv = Export::build('csv', ['When', 'Staff', 'What', 'Account', 'Customer', 'Amount', 'Detail', 'Record'], $rows->map(fn ($r) => [Carbon::parse($r['at'])->format('Y-m-d H:i'), $r['staff'], $r['what'],
                $r['customer']?->account, $r['customer']?->name, $r['amount'] === null ? '' : number_format($r['amount'], 2, '.', ''), $r['detail'], $r['ref']]));
            $name = 'money-audit-'.$from->format('Y-m-d').'-to-'.$to->format('Y-m-d').'.csv';
            ExportLog::create(['user_id' => $request->user()->id, 'file' => $name, 'type' => 'csv', 'bytes' => strlen($csv), 'route' => 'caboose.money-audit', 'url' => $request->fullUrl(), 'ip' => $request->ip(), 'created_at' => now()]);

            return response($csv, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
        }
        $page = max(1, (int) $request->query('page', 1));
        $byStaff = $rows->groupBy('staff')->map(fn ($g, $name) => ['name' => $name, 'user_id' => $g->first()['user_id'], 'n' => $g->count(),
            'credits' => -$g->where('amount', '<', 0)->whereIn('kind', ['ledger'])->sum('amount'), 'refunds' => $g->where('what', 'Refund requested')->sum('amount')])->sortByDesc('n')->values();

        return view('backend.caboose.money-audit', ['f' => $f, 'from' => $from, 'to' => $to, 'byStaff' => $byStaff,
            'rows' => new LengthAwarePaginator($rows->forPage($page, 10)->values(), $rows->count(), 10, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'staff' => User::orderBy('name')->get(['id', 'name'])]);
    }
}
