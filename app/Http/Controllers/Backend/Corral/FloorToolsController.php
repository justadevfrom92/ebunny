<?php

namespace App\Http\Controllers\Backend\Corral;

use App\Http\Controllers\Controller;
use App\Models\Callback;
use App\Models\Customer;
use App\Models\CustomerTag;
use App\Models\LedgerEntry;
use App\Models\NoteTemplate;
use App\Models\Phonecall;
use App\Models\SaveAttempt;
use App\Models\SaveOffer;
use App\Models\StaffShift;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\History;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Corral: Bulk Notes from a list of account numbers, the Leads' Live Board, and Save Offers. */
class FloorToolsController extends Controller
{
    private function leadsOnly(Request $request): void
    {
        abort_unless($request->user()->isLead() || $request->user()->can('configure'), 403);
    }

    // ---------- Bulk Notes ----------

    /** Account numbers out of pasted text: one per line, or split by commas or spaces. */
    private function accounts(string $text): array
    {
        return array_values(array_unique(array_filter(preg_split('/[\s,;]+/', $text), fn ($a) => $a !== '')));
    }

    public function bulkNotes(Request $request): View
    {
        return view('backend.corral.bulk-notes', ['templates' => NoteTemplate::orderBy('name')->get(), 'preview' => null]);
    }

    /** First a check (which accounts were found), then with confirm=1 the notes go on. */
    public function storeBulkNotes(Request $request): View|RedirectResponse
    {
        $request->mergeIfMissing(['mode' => 'note']);
        $data = $request->validate([
            'accounts' => ['required', 'string', 'max:20000'],
            'mode' => ['nullable', Rule::in(['note', 'tag', 'untag'])],
            'category' => ['nullable', 'required_if:mode,note', Rule::in(array_keys(config('corral.note_categories')))],
            'body' => ['nullable', 'required_if:mode,note', 'string', 'max:2000'],
            'tag' => ['nullable', 'required_if:mode,tag,untag', 'string', 'max:40'],
            'pin' => ['nullable', 'boolean'],
        ], ['accounts.required' => 'Paste at least one account number.', 'body.required_if' => 'Write the note.', 'tag.required_if' => 'Type the tag.']);
        $data['mode'] ??= 'note';
        $list = $this->accounts($data['accounts']);
        if (count($list) > 500) {
            return back()->withInput()->withErrors(['accounts' => 'Up to 500 accounts at a time; this has '.count($list).'.']);
        }
        $found = Customer::whereIn('account', $list)->get(['id', 'account', 'name']);
        $missing = array_values(array_diff($list, $found->pluck('account')->all()));
        if (! $request->boolean('confirm')) {
            return view('backend.corral.bulk-notes', ['templates' => NoteTemplate::orderBy('name')->get(), 'preview' => ['found' => $found, 'missing' => $missing], 'data' => $data]);
        }
        $user = $request->user();
        if ($data['mode'] !== 'note') {
            $tag = trim($data['tag']);
            $n = DB::transaction(function () use ($found, $tag, $data, $user) {
                $n = 0;
                foreach ($found as $c) {
                    if ($data['mode'] === 'tag') {
                        $n += CustomerTag::firstOrCreate(['customer_id' => $c->id, 'tag' => $tag], ['user_id' => $user->id])->wasRecentlyCreated ? 1 : 0;
                    } else {
                        $n += CustomerTag::where('customer_id', $c->id)->where('tag', $tag)->delete();
                    }
                }

                return $n;
            });
            History::record(['model' => 'TicketCustomer_model', 'group' => 'Account Attributes', 'action' => 'updated', 'summary' => 'Bulk tag “'.$tag.'” '.($data['mode'] === 'tag' ? 'added to' : 'removed from').' '.$n.' accounts']);

            return redirect()->route('corral.bulk-notes')->with('status', 'Tag “'.$tag.'” '.($data['mode'] === 'tag' ? 'added to' : 'removed from').' '.$n.' '.str('account')->plural($n)
                .($found->count() > $n ? ' ('.($found->count() - $n).' already '.($data['mode'] === 'tag' ? 'had it' : 'didn\'t have it').')' : '').($missing ? '. Not found: '.implode(', ', array_slice($missing, 0, 20)) : '').'.');
        }
        DB::transaction(function () use ($found, $data, $user, $request) {
            foreach ($found as $c) {
                $c->notes()->create(['user_id' => $user->id, 'author' => $user->name, 'category' => $data['category'], 'action' => 'Bulk Note', 'priority' => 'Normal', 'body' => $data['body']]
                    + ($request->boolean('pin') ? ['pinned_at' => now(), 'pinned_by' => $user->id] : []));
            }
        });
        History::record(['model' => 'TicketCustomer_model', 'group' => 'Account Attributes', 'action' => 'updated', 'summary' => 'Bulk note on '.$found->count().' accounts: '.str($data['body'])->limit(80)]);

        return redirect()->route('corral.bulk-notes')->with('status', 'Note added to '.$found->count().' '.str('account')->plural($found->count()).($missing ? '. Not found: '.implode(', ', array_slice($missing, 0, 20)).(count($missing) > 20 ? ' and '.(count($missing) - 20).' more' : '') : '').'.');
    }

    // ---------- Live Board ----------

    /** Who's on a call, away, online or offline right now, with today's shift and numbers. Leads only. */
    public function liveBoard(Request $request): View
    {
        $this->leadsOnly($request);
        $since = now()->subMinutes(15)->timestamp;
        $online = DB::table('sessions')->whereNotNull('user_id')->where('last_activity', '>=', $since)->selectRaw('user_id, max(last_activity) at')->groupBy('user_id')->pluck('at', 'user_id');
        // On a call: started and not over yet (calls still going have no length yet)
        $calls = Phonecall::where('started_at', '>=', now()->subHours(3))->where('started_at', '<=', now())->get()
            ->filter(fn ($p) => $p->duration_sec ? $p->started_at->copy()->addSeconds($p->duration_sec)->gte(now()) : $p->started_at->gte(now()->subHour()))->keyBy('user_id');
        $today = today('America/Chicago');
        $callsToday = Phonecall::where('started_at', '>=', $today->copy()->setTimezone('UTC'))->whereNotNull('user_id')->selectRaw('user_id, count(*) n')->groupBy('user_id')->pluck('n', 'user_id');
        $tickets = SupportTicket::active()->whereNotNull('assigned_to')->selectRaw('assigned_to, count(*) n')->groupBy('assigned_to')->pluck('n', 'assigned_to');
        $cbs = Callback::open()->whereNotNull('claimed_by')->selectRaw('claimed_by, count(*) n')->groupBy('claimed_by')->pluck('n', 'claimed_by');
        $shifts = StaffShift::whereDate('day', $today->toDateString())->get()->keyBy('user_id');
        $people = User::with('role')->where('active', true)->orderBy('name')->get()->filter(fn ($u) => $u->hasPerm('corral') || $shifts->has($u->id))
            ->map(function ($u) use ($online, $calls, $callsToday, $tickets, $cbs, $shifts) {
                $key = match (true) {
                    $calls->has($u->id) => 'call',
                    $u->isOut() => 'out',
                    $u->availabilityKey() === 'away' => 'away',
                    isset($online[$u->id]) => $u->availabilityKey() === 'busy' ? 'busy' : 'online',
                    default => 'offline',
                };

                return ['user' => $u, 'status' => $key, 'call' => $calls->get($u->id), 'last' => isset($online[$u->id]) ? Carbon::createFromTimestamp($online[$u->id]) : $u->last_login_at,
                    'calls' => (int) ($callsToday[$u->id] ?? 0), 'tickets' => (int) ($tickets[$u->id] ?? 0), 'callbacks' => (int) ($cbs[$u->id] ?? 0), 'shift' => $shifts->get($u->id)];
            })->sortBy(fn ($p) => [array_search($p['status'], array_keys(self::BOARD), true), $p['user']->name])->values();

        return view('backend.corral.live-board', ['people' => $people, 'counts' => $people->countBy('status'),
            'overdue' => Callback::overdue()->count(), 'unassigned' => SupportTicket::active()->whereNull('assigned_to')->count()]);
    }

    public const BOARD = ['call' => ['On a call', 'cyan'], 'online' => ['Available', 'ok'], 'busy' => ['Busy', 'warn'], 'away' => ['Away', 'warn'], 'out' => ['Out of office', 'bad'], 'offline' => ['Signed out', '']];

    // ---------- Save Offers ----------

    public function saveOffers(Request $request): View
    {
        $this->leadsOnly($request);
        $from = today()->subDays(90);
        $stats = SaveAttempt::where('created_at', '>=', $from)->selectRaw('save_offer_id, count(*) n, sum(case when outcome = "saved" then 1 else 0 end) saved')->groupBy('save_offer_id')->get()->keyBy('save_offer_id');

        return view('backend.corral.save-offers', ['offers' => SaveOffer::orderByDesc('active')->orderBy('name')->get(), 'stats' => $stats,
            'byReason' => SaveAttempt::where('created_at', '>=', $from)->selectRaw('reason, count(*) n, sum(case when outcome = "saved" then 1 else 0 end) saved')->groupBy('reason')->get(),
            'recent' => SaveAttempt::with(['customer', 'user', 'offer'])->latest('id')->paginate(10), 'edit' => $request->filled('edit') ? SaveOffer::find($request->integer('edit')) : null]);
    }

    public function storeSaveOffer(Request $request, ?SaveOffer $offer = null): RedirectResponse
    {
        $this->leadsOnly($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'reasons' => ['required', 'array', 'min:1'], 'reasons.*' => [Rule::in(array_keys(config('corral.leave_reasons')))],
            'script' => ['required', 'string', 'max:2000'],
            'credit' => ['nullable', 'numeric', 'min:0', 'max:500'],
        ], ['reasons.required' => 'Pick at least one reason it fits.']);
        $data['credit'] = $data['credit'] ?? null ?: null;
        $data['active'] = $request->boolean('active', true);
        $offer?->exists ? $offer->update($data) : $offer = SaveOffer::create($data);

        return redirect()->route('corral.save-offers')->with('status', 'Save offer “'.$offer->name.'” saved.');
    }

    /** Record what happened when staff made an offer on the move-out or cancel page; a kept offer with a credit adds it as a pending bill credit. */
    public function attempt(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'save_offer_id' => ['required', Rule::exists('save_offers', 'id')->where('active', true)],
            'action' => ['required', Rule::in(['move-out', 'cancel-order'])],
            'outcome' => ['required', Rule::in(['saved', 'declined'])],
            'reason' => ['nullable', Rule::in(array_keys(config('corral.leave_reasons')))],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $offer = SaveOffer::find($data['save_offer_id']);
        $user = $request->user();
        DB::transaction(function () use ($customer, $data, $offer, $user) {
            SaveAttempt::create(['customer_id' => $customer->id, 'user_id' => $user->id] + $data);
            if ($data['outcome'] === 'saved' && $offer->credit) {
                LedgerEntry::create(['customer_id' => $customer->id, 'kind' => 'credit', 'amount' => $offer->credit, 'description' => 'Save offer: '.$offer->name, 'user_id' => $user->id]);
            }
            $customer->notes()->create(['user_id' => $user->id, 'author' => $user->name, 'category' => 'Account', 'action' => 'Save Offer', 'priority' => 'Normal',
                'body' => 'Offered “'.$offer->name.'” before '.($data['action'] === 'move-out' ? 'a move-out' : 'cancelling the order').': '.($data['outcome'] === 'saved' ? 'they stayed' : 'they said no').'.'
                    .($data['outcome'] === 'saved' && $offer->credit ? ' Pending bill credit of $'.number_format($offer->credit, 2).' added.' : '').(! empty($data['note']) ? ' '.$data['note'] : '')]);
        });

        return $data['outcome'] === 'saved'
            ? redirect()->route('corral.customers.show', $customer)->with('status', 'Saved: '.$customer->name.' is staying with “'.$offer->name.'”.'.($offer->credit ? ' A $'.number_format($offer->credit, 2).' bill credit is pending.' : ''))
            : redirect()->route('corral.customers.action', [$customer, $data['action']])->with('status', 'Recorded: they said no to “'.$offer->name.'”. Try another offer, or go ahead below.');
    }
}
