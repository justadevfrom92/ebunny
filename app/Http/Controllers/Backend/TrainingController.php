<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\GuideArticle;
use App\Models\QuizAttempt;
use App\Models\TrainingItem;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Account → Training: the new-hire checklist. Everyone ticks off their own steps; a Lead signs each one off.
 * Leads keep the list (add, reorder by number, remove) and see where each person is.
 */
class TrainingController extends Controller
{
    public function index(Request $request): View
    {
        $me = $request->user();
        $person = $me;
        if ($request->filled('person')) {
            abort_unless($me->isLead(), 403);
            $person = User::findOrFail($request->integer('person'));
        }
        $items = TrainingItem::with('article')->orderBy('sort')->orderBy('id')->get();
        $progress = DB::table('training_progress')->where('user_id', $person->id)->get()->keyBy('training_item_id');
        $team = collect();
        if ($me->isLead()) {
            $done = DB::table('training_progress')->whereNotNull('signed_off_at')->selectRaw('user_id, count(*) n')->groupBy('user_id')->pluck('n', 'user_id');
            $ticked = DB::table('training_progress')->whereNotNull('done_at')->selectRaw('user_id, count(*) n, max(done_at) last')->groupBy('user_id')->get()->keyBy('user_id');
            $team = User::where('active', true)->whereIn('id', $ticked->keys())->orderBy('name')->get()
                ->map(fn ($u) => ['user' => $u, 'ticked' => (int) ($ticked[$u->id]->n ?? 0), 'signed' => (int) ($done[$u->id] ?? 0), 'last' => $ticked[$u->id]->last ?? null]);
        }

        // Quiz scores: this person's best try on each how-to; for Leads, everyone's average best score
        $best = QuizAttempt::with('article')->where('user_id', $person->id)->get()->groupBy('guide_article_id')->map(fn ($g) => $g->sortByDesc(fn ($t) => [$t->percent(), $t->id])->first());
        $quizTeam = $me->isLead() ? QuizAttempt::with('user')->get()->groupBy('user_id')->map(fn ($g) => ['user' => $g->first()->user,
            'quizzes' => $g->pluck('guide_article_id')->unique()->count(), 'avg' => (int) round($g->groupBy('guide_article_id')->map(fn ($a) => $a->max(fn ($t) => $t->percent()))->avg())])->filter(fn ($r) => $r['user'])->sortBy(fn ($r) => $r['user']->name)->values() : collect();

        return view('backend.training.index', ['best' => $best, 'quizTeam' => $quizTeam, 'quizzes' => GuideArticle::whereHas('quizQuestions')->withCount('quizQuestions')->orderBy('title')->get(),
            'items' => $items, 'progress' => $progress, 'person' => $person, 'me' => $me, 'team' => $team,
            'everyone' => $me->isLead() ? User::where('active', true)->orderBy('name')->get(['id', 'name']) : collect(), 'articles' => GuideArticle::orderBy('title')->get(['id', 'title'])]);
    }

    /** Tick or untick one of your own steps (a signed-off step stays as is) */
    public function toggle(Request $request, TrainingItem $item): RedirectResponse
    {
        $row = DB::table('training_progress')->where('user_id', $request->user()->id)->where('training_item_id', $item->id)->first();
        abort_if($row?->signed_off_at, 403, 'A Lead already signed this off.');
        DB::table('training_progress')->updateOrInsert(['user_id' => $request->user()->id, 'training_item_id' => $item->id], ['done_at' => $row?->done_at ? null : now()]);

        return redirect()->to(route('admin.training').'#item-'.$item->id)->with('status', $row?->done_at ? 'Unticked.' : 'Ticked: a Lead will sign it off.');
    }

    /** Lead: sign off (or undo) a step for someone */
    public function signOff(Request $request, TrainingItem $item, User $user): RedirectResponse
    {
        abort_unless($request->user()->isLead() && $request->user()->id !== $user->id, 403);
        $row = DB::table('training_progress')->where('user_id', $user->id)->where('training_item_id', $item->id)->first();
        DB::table('training_progress')->updateOrInsert(['user_id' => $user->id, 'training_item_id' => $item->id], $row?->signed_off_at
            ? ['signed_off_at' => null, 'signed_off_by' => null]
            : ['signed_off_at' => now(), 'signed_off_by' => $request->user()->id, 'done_at' => $row?->done_at ?? now()]);

        return redirect()->to(route('admin.training', ['person' => $user->id]).'#item-'.$item->id)->with('status', $row?->signed_off_at ? 'Sign-off removed.' : 'Signed off for '.$user->name.'.');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isLead(), 403);
        $in = $request->validate(['title' => ['required', 'string', 'max:150'], 'details' => ['nullable', 'string', 'max:2000'], 'guide_article_id' => ['nullable', 'exists:guide_articles,id'], 'sort' => ['nullable', 'integer', 'min:0', 'max:999']]);
        $in['sort'] ??= (int) TrainingItem::max('sort') + 10;
        TrainingItem::create($in);

        return redirect()->route('admin.training')->with('status', 'Step added.');
    }

    public function destroy(Request $request, TrainingItem $item): RedirectResponse
    {
        abort_unless($request->user()->isLead(), 403);
        $item->delete();

        return redirect()->route('admin.training')->with('status', 'Step removed.');
    }
}
