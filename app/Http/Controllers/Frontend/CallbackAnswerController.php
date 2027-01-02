<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Callback;
use App\Support\CallbackFixed;
use Illuminate\View\View;

/** The Yes / No links in the "Was this fixed?" text after a call back. */
class CallbackAnswerController extends Controller
{
    public function answer(string $token, string $answer): View
    {
        $cb = Callback::where('fixed_token', $token)->first();
        if ($cb) {
            CallbackFixed::answer($cb, $answer);
        }
        $said = $cb?->fresh()->fixed_answer;

        return view('frontend.answer', ['title' => 'Thanks for Telling Us', 'ok' => (bool) $cb,
            'message' => $said === 'yes' ? 'Great, we\'re glad it\'s fixed. Thank you!' : 'Sorry it\'s not fixed yet. We\'ll call you back soon.']);
    }
}
