<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\GuideArticle;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A short multiple-choice quiz on a Staff Guide how-to. Anyone takes it (scores show on Training); Leads write the questions. */
class QuizController extends Controller
{
    public function show(Request $request, GuideArticle $article): View
    {
        return view('backend.guide.quiz', ['a' => $article, 'questions' => QuizQuestion::where('guide_article_id', $article->id)->orderBy('id')->get(),
            'mine' => QuizAttempt::where('guide_article_id', $article->id)->where('user_id', $request->user()->id)->latest('id')->limit(5)->get(),
            'result' => session('quiz_result')]);
    }

    public function submit(Request $request, GuideArticle $article): RedirectResponse
    {
        $questions = QuizQuestion::where('guide_article_id', $article->id)->orderBy('id')->get();
        abort_if($questions->isEmpty(), 404);
        $answers = (array) $request->input('answers', []);
        if (count(array_filter($answers, fn ($v) => $v !== null && $v !== '')) < $questions->count()) {
            return back()->withInput()->withErrors(['answers' => 'Answer every question.']);
        }
        $score = $questions->filter(fn ($q) => isset($answers[$q->id]) && (int) $answers[$q->id] === $q->answer)->count();
        QuizAttempt::create(['user_id' => $request->user()->id, 'guide_article_id' => $article->id, 'score' => $score, 'total' => $questions->count(),
            'answers' => collect($answers)->map(fn ($v) => (int) $v)->all(), 'created_at' => now()]);

        return redirect()->route('admin.quiz', $article)->with('quiz_result', ['score' => $score, 'total' => $questions->count(), 'answers' => collect($answers)->map(fn ($v) => (int) $v)->all()])
            ->with('status', 'You got '.$score.' of '.$questions->count().' right.');
    }

    /** Lead: add a question (2 to 4 choices, one right answer) */
    public function store(Request $request, GuideArticle $article): RedirectResponse
    {
        abort_unless($request->user()->isLead(), 403);
        $data = $request->validate([
            'question' => ['required', 'string', 'max:300'],
            'choices' => ['required', 'array', 'min:2', 'max:4'], 'choices.*' => ['nullable', 'string', 'max:200'],
            'answer' => ['required', 'integer', 'between:0,3'],
        ]);
        $choices = array_values(array_filter($data['choices'], fn ($c) => trim((string) $c) !== ''));
        $right = $data['choices'][$data['answer']] ?? null;
        if (count($choices) < 2 || trim((string) $right) === '') {
            return back()->withInput()->withErrors(['choices' => 'Give at least two choices, and mark one that has text as the right answer.']);
        }
        QuizQuestion::create(['guide_article_id' => $article->id, 'question' => $data['question'], 'choices' => $choices, 'answer' => array_search($right, $choices, true)]);

        return redirect()->to(route('admin.quiz', $article).'#add-question')->with('status', 'Question added.');
    }

    public function destroy(Request $request, GuideArticle $article, QuizQuestion $question): RedirectResponse
    {
        abort_unless($request->user()->isLead() && $question->guide_article_id === $article->id, 403);
        $question->delete();

        return back()->with('status', 'Question removed.');
    }
}
