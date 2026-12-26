<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\CoachingNote;
use App\Models\User;
use App\Support\NewHireChecklist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Account → Staff Coaching (Leads only): private coaching notes about each staff member, and the new hire checklist.
 * Staff never see their own coaching notes.
 */
class CoachingController extends Controller
{
    private function leads(Request $request): void
    {
        abort_unless($request->user()->isLead(), 403);
    }

    public function index(Request $request): View
    {
        $this->leads($request);
        $days = (int) config('corral.new_hire_days');
        $staff = User::with('role')->where('active', true)->orderBy('name')->get()->filter(fn ($u) => $u->hasPerm('corral') || $u->hasPerm('ranger'))->values();
        $last = DB::table('coaching_notes')->selectRaw('user_id, max(created_at) at, count(*) n')->groupBy('user_id')->get()->keyBy('user_id');
        $rows = $staff->map(fn ($u) => ['u' => $u, 'new' => ($u->hired_on ?? $u->created_at)?->gte(today()->subDays($days)), 'progress' => NewHireChecklist::progress($u),
            'notes' => (int) ($last[$u->id]->n ?? 0), 'last' => isset($last[$u->id]) ? Carbon::parse($last[$u->id]->at) : null]);

        return view('backend.account.coaching', ['rows' => $rows->sortByDesc('new')->values(),
            'due' => DB::table('coaching_notes')->join('users', 'users.id', '=', 'coaching_notes.user_id')->whereNotNull('follow_up_on')->whereDate('follow_up_on', '<=', today()->toDateString())
                ->where('author_id', $request->user()->id)->orderBy('follow_up_on')->get(['coaching_notes.*', 'users.name'])]);
    }

    public function show(Request $request, User $user): View
    {
        $this->leads($request);
        abort_if($user->is($request->user()), 403);

        return view('backend.account.coaching-show', ['u' => $user->load('role', 'manager'), 'checklist' => NewHireChecklist::for($user),
            'notes' => CoachingNote::with('author')->where('user_id', $user->id)->latest('id')->paginate(10)]);
    }

    public function storeNote(Request $request, User $user): RedirectResponse
    {
        $this->leads($request);
        abort_if($user->is($request->user()), 403);
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(config('corral.coaching_kinds')))], 'body' => ['required', 'string', 'max:3000'],
            'follow_up_on' => ['nullable', 'date', 'after:today']]);
        CoachingNote::create($data + ['user_id' => $user->id, 'author_id' => $request->user()->id]);

        return redirect()->route('admin.coaching.show', $user)->with('status', 'Coaching note saved. Only Leads see it.');
    }

    public function destroyNote(Request $request, CoachingNote $note): RedirectResponse
    {
        $this->leads($request);
        abort_unless($note->author_id === $request->user()->id, 403);
        $note->delete();

        return back()->with('status', 'Coaching note removed.');
    }

    /** Tick or untick a checklist step a Lead checks by hand */
    public function step(Request $request, User $user, string $step): RedirectResponse
    {
        $this->leads($request);
        $steps = config('corral.new_hire_steps');
        abort_unless(isset($steps[$step]) && $steps[$step][1] === null, 404);
        $done = DB::table('onboarding_steps')->where('user_id', $user->id)->where('step', $step)->whereNotNull('done_at')->exists();
        DB::table('onboarding_steps')->updateOrInsert(['user_id' => $user->id, 'step' => $step], ['done_at' => $done ? null : now(), 'done_by' => $done ? null : $request->user()->id]);

        return back()->with('status', ($done ? 'Unticked: ' : 'Done: ').$steps[$step][0].'.');
    }
}
