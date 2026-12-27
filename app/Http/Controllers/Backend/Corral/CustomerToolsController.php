<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\ContactAttempt;
use App\Models\Customer;
use App\Models\CustomerTag;
use App\Models\Note;
use App\Models\SavedSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pinned notes and tags on a Corral account, and saved Customer Searches. */
class CustomerToolsController extends Controller
{
    /** Pin a note to the top of the account, or unpin it. */
    public function pin(Request $request, Note $note): RedirectResponse
    {
        abort_unless($note->customer_id, 404);
        $note->forceFill($note->pinned_at ? ['pinned_at' => null, 'pinned_by' => null] : ['pinned_at' => now(), 'pinned_by' => $request->user()->id])->save();

        return redirect(route('corral.customers.show', $note->customer).'#'.($note->pinned_at ? 'pinned' : 'all-notes'))
            ->with('status', 'Note #'.$note->id.($note->pinned_at ? ' pinned to the top of the account.' : ' unpinned.'));
    }

    /** Log a call, text or email try. Past the daily limit (config corral.contact_attempts) it has to be confirmed. */
    public function attempt(Request $request, Customer $customer): RedirectResponse
    {
        $cfg = config('corral.contact_attempts');
        $data = $request->validate([
            'method' => ['required', Rule::in(array_keys($cfg['outcomes']))],
            'outcome' => ['required', Rule::in($cfg['outcomes'][$request->input('method')] ?? [])],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['outcome.in' => 'Pick how it went for that kind of contact.']);
        $today = ContactAttempt::today($customer);
        if ($today >= $cfg['daily_limit'] && ! $request->boolean('over_limit')) {
            return redirect()->to(route('corral.customers.show', $customer).'#attempts')->withInput()
                ->withErrors(['over_limit' => 'This customer has already been tried '.$today.' times today (the limit is '.$cfg['daily_limit'].'). Tick "Log it anyway" to save this one.']);
        }
        ContactAttempt::create($data + ['customer_id' => $customer->id, 'user_id' => $request->user()->id, 'created_at' => now()]);
        // The number doesn't work: My Account asks the customer for a new one (config corral.contact_attempts.bad_phone)
        if (in_array($data['outcome'], config('corral.contact_attempts.bad_phone'), true)) {
            $customer->forceFill(['phone_bad_at' => now(), 'phone_bad_reason' => $data['outcome']])->save();
        }
        if (in_array($data['outcome'], config('corral.contact_attempts.bad_email'), true)) {
            $customer->forceFill(['email_bounced_at' => now()])->save();
        }

        return redirect()->to(route('corral.customers.show', $customer).'#attempts')->with('status', 'Contact attempt logged ('.ucfirst($data['method']).': '.$data['outcome'].').');
    }

    public function addTag(Request $request, Customer $customer): RedirectResponse
    {
        $tag = CustomerTag::clean((string) $request->validate(['tag' => ['required', 'string', 'max:40']])['tag']);
        // Same spelling as a tag already in use, whatever the capitals
        $tag = collect(CustomerTag::inUse())->first(fn ($t) => mb_strtolower($t) === mb_strtolower($tag)) ?? $tag;
        $made = CustomerTag::firstOrCreate(['customer_id' => $customer->id, 'tag' => $tag], ['user_id' => $request->user()->id]);

        return redirect(route('corral.customers.show', $customer).'#tags')->with('status', $made->wasRecentlyCreated ? 'Tag "'.$tag.'" added.' : 'The account already has the tag "'.$tag.'".');
    }

    public function removeTag(CustomerTag $tag): RedirectResponse
    {
        $tag->delete();

        return redirect(route('corral.customers.show', $tag->customer).'#tags')->with('status', 'Tag "'.$tag->tag.'" removed.');
    }

    /** Save the Customer Search you're looking at under a name. */
    public function saveSearch(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'q' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', 'string', 'max:40'], 'status' => ['nullable', 'string', 'max:60'],
            'exception' => ['nullable', 'string', 'max:60'], 'tag' => ['nullable', 'string', 'max:40'], 'limit' => ['nullable', 'integer', Rule::in([0, 10, 25, 50, 100])],
        ]);
        $filters = collect($data)->except('name')->reject(fn ($v) => $v === null || $v === '')->all();
        abort_if(collect($filters)->except('limit')->isEmpty(), 422, 'Search for something first.');
        $s = SavedSearch::updateOrCreate(['user_id' => $request->user()->id, 'name' => $data['name']], ['filters' => $filters]);

        return redirect($s->url())->with('status', 'Search saved as "'.$s->name.'".');
    }

    public function deleteSearch(Request $request, SavedSearch $search): RedirectResponse
    {
        abort_unless($search->user_id === $request->user()->id, 404);
        $search->delete();

        return back()->with('status', 'Saved search "'.$search->name.'" deleted.');
    }
}
