<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\ExportSchedule;
use App\Models\SavedReport;
use App\Models\SavedSearch;
use App\Models\SharedLoginAlert;
use App\Models\User;
use App\Support\History;
use App\Support\ScheduledExports;
use App\Support\Scorecards;
use App\Support\StaffWatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Staff scorecards (Corral), shared sign-ins and unused accounts (Sheriff), scheduled exports and quiet hours (your Account). */
class StaffToolsController extends Controller
{
    private function leadsOnly(Request $request): void
    {
        abort_unless($request->user()->isLead() || $request->user()->can('configure'), 403, 'Staff scorecards are for Leads.');
    }

    private function period(Request $request): string
    {
        return array_key_exists((string) $request->query('period'), Scorecards::PERIODS) ? $request->query('period') : 'month';
    }

    public function scorecards(Request $request): View
    {
        $this->leadsOnly($request);
        $period = $this->period($request);
        $all = Scorecards::table($period);
        $page = max(1, (int) $request->query('page', 1));

        return view('backend.corral.scorecards', ['period' => $period, 'totals' => collect(array_keys(Scorecards::MEASURES))->mapWithKeys(fn ($k) => [$k => $k === 'talk' ? null : $all->sum($k)]),
            'rows' => new LengthAwarePaginator($all->forPage($page, 10)->values(), $all->count(), 10, $page, ['path' => $request->url(), 'query' => $request->query()])]);
    }

    public function scorecard(Request $request, User $user): View
    {
        $this->leadsOnly($request);
        $period = $this->period($request);

        return view('backend.corral.scorecard', ['u' => $user, 'period' => $period, 'days' => Scorecards::days($user, $period),
            'total' => Scorecards::table($period)->firstWhere('user.id', $user->id)]);
    }

    // ---------- Sheriff ----------

    public function sharedLogins(): View
    {
        return view('backend.sheriff.shared-logins', ['now' => StaffWatch::shared(), 'users' => User::whereIn('id', StaffWatch::shared()->keys())->get()->keyBy('id'),
            'alerts' => SharedLoginAlert::with('user')->latest('id')->paginate(10)]);
    }

    public function unusedStaff(): View
    {
        return view('backend.sheriff.unused-staff', ['users' => StaffWatch::unused(), 'days' => (int) config('admin.unused_staff_days')]);
    }

    /** Turn off the picked unused accounts. */
    public function turnOffUnused(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']], ['ids.required' => 'Pick at least one account.'])['ids'];
        $unused = StaffWatch::unused()->whereIn('id', $ids)->reject(fn ($u) => $u->is($request->user()));
        foreach ($unused as $u) {
            $u->update(['active' => false]);
        }
        History::record(['model' => 'User_model', 'group' => 'Admin Changes', 'action' => 'updated', 'summary' => 'Turned off '.$unused->count().' unused staff accounts: '.$unused->pluck('name')->implode(', ')]);

        return back()->with('status', 'Turned off '.$unused->count().' '.str('account')->plural($unused->count()).': '.$unused->pluck('name')->implode(', ').'.');
    }

    // ---------- Your Account: scheduled exports, quiet hours ----------

    public function exports(Request $request): View
    {
        $u = $request->user();

        return view('backend.account.scheduled-exports', [
            'items' => ExportSchedule::with(['savedSearch', 'savedReport'])->where('user_id', $u->id)->latest('id')->paginate(10),
            'searches' => $u->hasPerm('corral') ? SavedSearch::where('user_id', $u->id)->orderBy('name')->get() : collect(),
            'reports' => $u->hasPerm('walker') ? SavedReport::visibleTo($u)->orderBy('name')->get() : collect(),
            'edit' => $request->query('edit') ? ExportSchedule::where('user_id', $u->id)->find($request->query('edit')) : null,
        ]);
    }

    private function exportData(Request $request): array
    {
        $u = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'what' => ['required', 'regex:/^(search|report):\d+$/'],
            'frequency' => ['required', Rule::in(array_keys(ExportSchedule::FREQUENCIES))],
            'weekday' => ['nullable', 'required_if:frequency,weekly', 'integer', 'between:1,7'],
            'month_day' => ['nullable', 'required_if:frequency,monthly', 'integer', 'between:1,28'],
            'hour' => ['required', 'integer', 'between:0,23'],
            'email' => ['required', 'email', 'max:200'],
        ]);
        [$source, $id] = explode(':', $data['what']);
        $ok = $source === 'search' ? SavedSearch::where('user_id', $u->id)->whereKey($id)->exists() : SavedReport::visibleTo($u)->whereKey($id)->exists();
        abort_unless($ok, 422, 'Pick one of your saved searches or reports.');

        return ['name' => $data['name'], 'source' => $source, 'saved_search_id' => $source === 'search' ? (int) $id : null, 'saved_report_id' => $source === 'report' ? (int) $id : null,
            'frequency' => $data['frequency'], 'weekday' => $data['frequency'] === 'weekly' ? $data['weekday'] : null, 'month_day' => $data['frequency'] === 'monthly' ? $data['month_day'] : null,
            'hour' => $data['hour'], 'email' => $data['email'], 'active' => $request->boolean('active', true)];
    }

    public function storeExport(Request $request): RedirectResponse
    {
        $s = ExportSchedule::create($this->exportData($request) + ['user_id' => $request->user()->id]);

        return redirect()->route('admin.scheduled-exports')->with('status', '"'.$s->name.'" scheduled: '.$s->scheduleLabel().'. First one goes out '.$s->nextRun()->setTimezone(config('corral.text_hours.timezone'))->format('D n/j g:i A').'.');
    }

    public function updateExport(Request $request, ExportSchedule $schedule): RedirectResponse
    {
        abort_unless($schedule->user_id === $request->user()->id, 404);
        $schedule->update($this->exportData($request));

        return redirect()->route('admin.scheduled-exports')->with('status', '"'.$schedule->name.'" saved'.($schedule->active ? ': '.$schedule->scheduleLabel().'.' : '. It\'s paused.'));
    }

    public function sendExport(Request $request, ExportSchedule $schedule): RedirectResponse
    {
        abort_unless($schedule->user_id === $request->user()->id, 404);

        return back()->with('status', '"'.$schedule->name.'": '.ScheduledExports::send($schedule));
    }

    public function destroyExport(Request $request, ExportSchedule $schedule): RedirectResponse
    {
        abort_unless($schedule->user_id === $request->user()->id, 404);
        $schedule->delete();

        return redirect()->route('admin.scheduled-exports')->with('status', '"'.$schedule->name.'" removed. No more emails from it.');
    }

    public function saveQuiet(Request $request): RedirectResponse
    {
        $data = $request->validate(['quiet' => ['nullable', 'boolean'], 'quiet_start' => ['nullable', 'required_if:quiet,1', 'integer', 'between:0,23'], 'quiet_end' => ['nullable', 'required_if:quiet,1', 'integer', 'between:0,23', 'different:quiet_start']],
            ['quiet_end.different' => 'Quiet hours need to end at a different time than they start.']);
        $on = $request->boolean('quiet');
        $request->user()->update(['quiet_start' => $on ? $data['quiet_start'] : null, 'quiet_end' => $on ? $data['quiet_end'] : null]);

        return redirect()->to(route('admin.settings').'#quiet')->with('status', $on ? 'Quiet hours: '.$request->user()->fresh()->quietLabel().'.' : 'Quiet hours off.');
    }
}
