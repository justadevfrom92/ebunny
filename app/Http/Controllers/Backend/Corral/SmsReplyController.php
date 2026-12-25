<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\SmsReply;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Corral → SMS Replies: saved texts staff pick in Send a Text, then edit before sending. */
class SmsReplyController extends Controller
{
    public function index(Request $request): View
    {
        $edit = $request->query('edit') ? SmsReply::find($request->query('edit')) : null;

        return view('backend.corral.sms-replies', ['replies' => SmsReply::with('user')->orderByDesc('active')->orderBy('name')->paginate(10)->withQueryString(), 'edit' => $edit]);
    }

    public function store(Request $request): RedirectResponse
    {
        $r = SmsReply::create($this->data($request) + ['user_id' => $request->user()->id]);

        return redirect()->route('corral.sms-replies')->with('status', 'Saved reply "'.$r->name.'" added.');
    }

    public function update(Request $request, SmsReply $reply): RedirectResponse
    {
        $reply->update($this->data($request));

        return redirect()->route('corral.sms-replies')->with('status', 'Saved reply "'.$reply->name.'" updated.');
    }

    public function destroy(SmsReply $reply): RedirectResponse
    {
        $reply->delete();

        return redirect()->route('corral.sms-replies')->with('status', 'Saved reply "'.$reply->name.'" deleted.');
    }

    private function data(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:60'], 'body' => ['required', 'string', 'max:480'], 'body_es' => ['nullable', 'string', 'max:480']])
            + ['active' => $request->boolean('active')];
    }
}
