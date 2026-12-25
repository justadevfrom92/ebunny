<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\GuideArticle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Account → Staff Guide: how-tos staff write for each other. Anyone can add one; the author or a Lead can change it. */
class GuideController extends Controller
{
    public function index(Request $request): View
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'topic' => ['nullable', Rule::in(GuideArticle::TOPICS)]]);
        $articles = GuideArticle::with(['author', 'editor'])
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%$s%")->orWhere('summary', 'like', "%$s%")->orWhere('steps', 'like', "%$s%")->orWhere('tips', 'like', "%$s%")))
            ->when($f['topic'] ?? null, fn ($q, $t) => $q->where('topic', $t))
            ->orderBy('title')->paginate(10)->withQueryString();

        return view('backend.guide.index', ['articles' => $articles, 'f' => $f]);
    }

    public function show(GuideArticle $article): View
    {
        $article->increment('views');

        return view('backend.guide.show', ['a' => $article->load(['author', 'editor'])]);
    }

    public function create(): View
    {
        return view('backend.guide.form', ['a' => new GuideArticle(['steps' => []])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $a = GuideArticle::create($this->data($request) + ['author_id' => $request->user()->id, 'updated_by' => $request->user()->id]);

        return redirect()->route('admin.guide.show', $a)->with('status', 'How-to added.');
    }

    public function edit(Request $request, GuideArticle $article): View
    {
        abort_unless($article->editableBy($request->user()), 403, 'Only the person who wrote this or a Lead can change it.');

        return view('backend.guide.form', ['a' => $article]);
    }

    public function update(Request $request, GuideArticle $article): RedirectResponse
    {
        abort_unless($article->editableBy($request->user()), 403);
        $article->update($this->data($request) + ['updated_by' => $request->user()->id]);

        return redirect()->route('admin.guide.show', $article)->with('status', 'How-to updated.');
    }

    public function destroy(Request $request, GuideArticle $article): RedirectResponse
    {
        abort_unless($article->editableBy($request->user()), 403);
        $article->delete();

        return redirect()->route('admin.guide')->with('status', 'How-to removed.');
    }

    /** Steps come in one per line; blank lines and leading "1." numbering are dropped */
    private function data(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'topic' => ['required', Rule::in(GuideArticle::TOPICS)],
            'summary' => ['nullable', 'string', 'max:1000'], 'steps' => ['required', 'string', 'max:10000'], 'tips' => ['nullable', 'string', 'max:3000'],
        ]);
        $steps = collect(preg_split('/\R/', $data['steps']))->map(fn ($s) => trim(preg_replace('/^\s*\d+[.)]\s*/', '', $s)))->filter()->values()->all();
        if (! $steps) {
            throw ValidationException::withMessages(['steps' => 'Add at least one step.']);
        }

        return ['steps' => $steps] + $data;
    }
}
