<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\CustomerTag;
use App\Models\DoNotCall;
use App\Models\Note;
use App\Models\PlanTerm;
use App\Models\User;
use App\Models\WorkItem;
use App\Support\CustomerTimeline;
use App\Support\Duplicates;
use App\Support\History;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Notes search, the account timeline, bulk tag/note, duplicate accounts, the do-not-call list, and queue assignment. */
class CorralToolsController extends Controller
{
    /** Notes Search: find notes across every account by words, category, author or dates. */
    public function notes(Request $request): View
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(array_keys(config('corral.note_categories')))],
            'author' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $searched = collect($f)->filter()->isNotEmpty();
        $notes = Note::with('customer')
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('body', 'like', '%'.$v.'%')->orWhere('action', 'like', '%'.$v.'%')))
            ->when($f['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($f['author'] ?? null, fn ($q, $v) => $q->where('author', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->latest('id')->paginate(10)->withQueryString();

        return view('backend.corral.notes-search', ['f' => $f, 'notes' => $notes, 'searched' => $searched,
            'authors' => Note::select('author')->distinct()->orderBy('author')->pluck('author')]);
    }

    /** Everything on one account in date order. */
    public function timeline(Request $request, Customer $customer): View
    {
        $type = array_key_exists((string) $request->query('type'), CustomerTimeline::TYPES) ? $request->query('type') : null;
        $all = CustomerTimeline::for($customer, $type);
        $page = max(1, (int) $request->query('page', 1));
        $rows = new LengthAwarePaginator($all->forPage($page, 10)->values(), $all->count(), 10, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('backend.corral.customers.timeline', ['c' => $customer, 'rows' => $rows, 'type' => $type]);
    }

    /** Add a tag or a note to the accounts picked in Customer Search. */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'exists:customers,id'],
            'do' => ['required', Rule::in(['tag', 'note'])],
            'tag' => ['nullable', 'required_if:do,tag', 'string', 'max:40'],
            'category' => ['nullable', 'required_if:do,note', Rule::in(array_keys(config('corral.note_categories')))],
            'body' => ['nullable', 'required_if:do,note', 'string', 'max:2000'],
        ], ['ids.required' => 'Pick at least one account.']);
        $customers = Customer::whereIn('id', $data['ids'])->get();
        $user = $request->user();
        if ($data['do'] === 'tag') {
            $tag = CustomerTag::clean($data['tag']);
            $tag = collect(CustomerTag::inUse())->first(fn ($t) => strcasecmp($t, $tag) === 0) ?? $tag;
            $added = 0;
            foreach ($customers as $c) {
                $added += CustomerTag::firstOrCreate(['customer_id' => $c->id, 'tag' => $tag], ['user_id' => $user->id])->wasRecentlyCreated ? 1 : 0;
            }
            $msg = 'Tag “'.$tag.'” added to '.$added.' '.str('account')->plural($added).($added < $customers->count() ? ' ('.($customers->count() - $added).' already had it)' : '').'.';
        } else {
            foreach ($customers as $c) {
                $c->notes()->create(['user_id' => $user->id, 'author' => $user->name, 'category' => $data['category'], 'action' => 'Bulk Note', 'priority' => 'Normal', 'body' => $data['body']]);
            }
            $msg = 'Note added to '.$customers->count().' '.str('account')->plural($customers->count()).'.';
        }
        History::record(['model' => 'TicketCustomer_model', 'group' => 'Account Attributes', 'action' => 'updated', 'summary' => 'Bulk '.$data['do'].' on '.$customers->count().' accounts: '.($data['tag'] ?? str($data['body'] ?? '')->limit(80))]);

        return back()->with('status', $msg);
    }

    /** Contracts ending soon: who has renewed, who hasn't, and which reminders went out. */
    public function expiry(Request $request): View
    {
        $windows = [30 => 'Next 30 days', 60 => 'Next 60 days', 90 => 'Next 90 days', 180 => 'Next 6 months', -30 => 'Ended in the last 30 days'];
        $days = array_key_exists((int) $request->query('days'), $windows) ? (int) $request->query('days') : 60;
        $show = in_array($request->query('show'), ['all', 'renewed', 'not-renewed'], true) ? $request->query('show') : 'all';
        // Renewed: a plan ordered after this one, still to start (the month-to-month rows made with the first order don't count)
        $renewedQ = fn ($q) => $q->whereExists(fn ($s) => $s->from('plan_terms as r')->whereColumn('r.customer_id', 'plan_terms.customer_id')
            ->whereIn('r.status', ['pending', 'not started'])->whereColumn('r.ordered_at', '>', 'plan_terms.ordered_at'));
        $base = PlanTerm::query()->whereNotNull('contract_end')
            ->when($days > 0, fn ($q) => $q->where('status', 'current')->whereBetween('contract_end', [today(), today()->addDays($days)]))
            ->when($days < 0, fn ($q) => $q->whereBetween('contract_end', [today()->addDays($days), today()->subDay()]))
            ->whereHas('customer', fn ($q) => $q->whereNull('merged_into_id'));
        $stats = ['ending' => (clone $base)->count(), 'renewed' => $renewedQ(clone $base)->count()];
        $stats['not'] = $stats['ending'] - $stats['renewed'];
        $months = PlanTerm::where('status', 'current')->whereBetween('contract_end', [today()->startOfMonth(), today()->addMonths(5)->endOfMonth()])
            ->get(['contract_end'])->countBy(fn ($t) => $t->contract_end->format('Y-m'));
        $terms = (clone $base)->with(['customer', 'plan'])
            ->when($show === 'renewed', $renewedQ)
            ->when($show === 'not-renewed', fn ($q) => $q->whereNot($renewedQ))
            ->orderBy('contract_end', $days < 0 ? 'desc' : 'asc')->orderBy('id')->paginate(10)->withQueryString();
        $ids = $terms->getCollection()->pluck('id');

        return view('backend.corral.plan-expiry', ['terms' => $terms, 'windows' => $windows, 'days' => $days, 'show' => $show, 'stats' => $stats, 'months' => $months,
            'renewals' => $terms->getCollection()->mapWithKeys(fn ($t) => [$t->id => PlanTerm::with('plan')->where('customer_id', $t->customer_id)
                ->whereIn('status', ['pending', 'not started'])->where('ordered_at', '>', $t->ordered_at)->latest('ordered_at')->first()]),
            'reminders' => DB::table('renewal_reminders')->whereIn('plan_term_id', $ids)->get()->groupBy('plan_term_id')]);
    }

    /** Accounts that look like the same customer. */
    public function duplicates(Request $request): View
    {
        $match = array_key_exists((string) $request->query('match'), Duplicates::MATCHES) ? $request->query('match') : null;
        $all = Duplicates::groups($match);
        $page = max(1, (int) $request->query('page', 1));

        return view('backend.corral.duplicates', ['match' => $match,
            'groups' => new LengthAwarePaginator($all->forPage($page, 10)->values(), $all->count(), 10, $page, ['path' => $request->url(), 'query' => $request->query()])]);
    }

    /** Do Not Call: numbers staff don't call. */
    public function dnc(Request $request): View
    {
        $q = preg_replace('/\D/', '', (string) $request->query('q'));

        return view('backend.corral.dnc', ['q' => $q, 'items' => DoNotCall::with(['customer', 'user'])->when($q, fn ($w) => $w->where('phone', 'like', '%'.$q.'%'))->latest('id')->paginate(10)->withQueryString()]);
    }

    public function dncStore(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:30'], 'reason' => ['nullable', 'string', 'max:200'], 'customer_id' => ['nullable', 'exists:customers,id']]);
        $digits = DoNotCall::digits($data['phone']);
        if (! $digits) {
            return back()->withInput()->withErrors(['phone' => 'Enter a 10-digit phone number.']);
        }
        $customerId = $data['customer_id'] ?? Customer::whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, '(', ''), ')', ''), ' ', ''), '-', '') like ?", ['%'.$digits])->value('id');
        $row = DoNotCall::firstOrCreate(['phone' => $digits], ['reason' => $data['reason'] ?? null, 'customer_id' => $customerId, 'user_id' => $request->user()->id]);
        if ($row->wasRecentlyCreated && $customerId) {
            Customer::find($customerId)->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Inquiry', 'action' => 'Do Not Call',
                'priority' => 'Normal', 'body' => DoNotCall::display($digits).' added to Do Not Call'.(! empty($data['reason']) ? ': '.$data['reason'] : '.')]);
        }

        return back()->with('status', DoNotCall::display($digits).($row->wasRecentlyCreated ? ' added to Do Not Call.' : ' is already on Do Not Call.'));
    }

    public function dncDestroy(Request $request, DoNotCall $number): RedirectResponse
    {
        if ($number->customer) {
            $number->customer->notes()->create(['user_id' => $request->user()->id, 'author' => $request->user()->name, 'category' => 'Inquiry', 'action' => 'Do Not Call',
                'priority' => 'Normal', 'body' => DoNotCall::display($number->phone).' taken off Do Not Call.']);
        }
        $number->delete();

        return back()->with('status', DoNotCall::display($number->phone).' taken off Do Not Call.');
    }

    /** Give a queue item to someone (or take it yourself), or hand it back. */
    public function assign(Request $request, WorkItem $item): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['nullable', 'exists:users,id']]);
        $to = isset($data['user_id']) ? User::find($data['user_id']) : null;
        $item->update(['assigned_to' => $to?->id, 'assigned_at' => $to ? now() : null]);
        if ($to && $to->id !== $request->user()->id) {
            AdminNotification::notify([$to], 'queue', 'Queue item #'.$item->id.' assigned to you',
                $request->user()->name.' gave you an item in '.(config('admin.queues.'.$item->queue)[0] ?? $item->queue).': '.$item->summary, route('corral.queues.show', [$item->queue, 'who' => 'mine']));
        }

        return back()->with('status', 'Item #'.$item->id.($to ? ' assigned to '.($to->id === $request->user()->id ? 'you' : $to->name).'.' : ' unassigned.'));
    }
}
