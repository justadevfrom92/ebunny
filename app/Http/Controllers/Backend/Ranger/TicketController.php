<?php

namespace App\Http\Controllers\Backend\Ranger;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Page;
use App\Models\RangerAgent;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\SupportTicketMessage;
use App\Models\TicketMacro;
use App\Models\User;
use App\Support\Feature;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ranger: the support tickets customers open from My Account. The queue, each ticket's conversation
 * (replies the customer sees, internal notes they don't), and for managers Take Over and Join In.
 */
class TicketController extends Controller
{
    public function dashboard(Request $request): View
    {
        $since = now()->subDays(30);
        $teams = collect(RangerAgent::TEAMS)->map(fn ($label, $team) => SupportTicket::approval($this->teamTickets($team)->where('rated_at', '>=', $since)) + ['label' => $label]);

        return view('backend.ranger.dashboard', [
            'counts' => [
                'new' => SupportTicket::where('status', 'new')->count(),
                'unassigned' => SupportTicket::active()->whereNull('assigned_to')->count(),
                'open' => SupportTicket::active()->count(),
                'solvedToday' => SupportTicket::whereDate('solved_at', today())->count(),
            ],
            'overall' => SupportTicket::approval(SupportTicket::where('rated_at', '>=', $since)),
            'teams' => $teams,
            'open' => SupportTicket::active()->with(['customer', 'assignee'])->orderByRaw($this->urgency())->get(),
            'managerRequests' => SupportTicket::active()->whereNotNull('manager_requested_at')->with(['customer', 'managerRequester'])->oldest('manager_requested_at')->get(),
            'manager' => RangerAgent::isManager($request->user()),
        ]);
    }

    public function index(Request $request): View
    {
        $f = $request->validate([
            'view' => ['nullable', 'in:active,mine,unassigned,manager,watching,done,all'],
            'customer' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(SupportTicket::STATUSES))],
            'team' => ['nullable', Rule::in(array_keys(RangerAgent::TEAMS))],
            'owner' => ['nullable', 'integer'],
            // Advanced search: words or numbers, where to look, and more filters
            'q' => ['nullable', 'string', 'max:200'],
            'in' => ['nullable', 'array'], 'in.*' => ['in:text,notes,people'],
            'priority' => ['nullable', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'topic' => ['nullable', Rule::in(array_keys(SupportTicket::TOPICS))],
            'channel' => ['nullable', Rule::in(array_keys(SupportTicket::CHANNELS))],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'handled_by' => ['nullable', 'integer'],
            'tag' => ['nullable', 'string', 'max:40'],
        ]);
        // A search looks through every ticket unless a list was picked
        $view = $f['view'] ?? (filled($f['q'] ?? null) ? 'all' : 'active');
        $me = $request->user();

        $tickets = SupportTicket::with(['customer', 'assignee'])
            ->when($view === 'active', fn ($x) => $x->active())
            ->when($view === 'mine', fn ($x) => $x->active()->where('assigned_to', $me->id))
            ->when($view === 'unassigned', fn ($x) => $x->active()->whereNull('assigned_to'))
            ->when($view === 'manager', fn ($x) => $x->active()->whereNotNull('manager_requested_at'))
            ->when($f['customer'] ?? null, fn ($x, $c) => $x->where('customer_id', $c))
            ->when($view === 'watching', fn ($x) => $x->whereHas('watchers', fn ($w) => $w->where('users.id', $me->id)))
            ->when($view === 'done', fn ($x) => $x->whereIn('status', ['solved', 'closed']))
            ->when($f['status'] ?? null, fn ($x, $s) => $x->where('status', $s))
            ->when($f['owner'] ?? null, fn ($x, $o) => $x->where('assigned_to', $o))
            ->when($f['team'] ?? null, fn ($x, $t) => $x->whereIn('assigned_to', RangerAgent::where('team', $t)->select('user_id')))
            ->when(filled($f['q'] ?? null), fn ($x) => $x->search($f['q'], $f['in'] ?? []))
            ->when($f['priority'] ?? null, fn ($x, $p) => $x->where('priority', $p))
            ->when($f['topic'] ?? null, fn ($x, $t) => $x->where('topic', $t))
            ->when($f['channel'] ?? null, fn ($x, $c) => $x->where('channel', $c))
            ->when($f['from'] ?? null, fn ($x, $d) => $x->where('created_at', '>=', $d.' 00:00:00'))
            ->when($f['to'] ?? null, fn ($x, $d) => $x->where('created_at', '<=', $d.' 23:59:59'))
            ->when($f['handled_by'] ?? null, fn ($x, $u) => $x->handledBy($u))
            ->when($f['tag'] ?? null, fn ($x, $tag) => $x->where('tags', 'like', '%'.json_encode($tag).'%'))
            ->orderByRaw(in_array($view, ['done', 'all'], true) ? 'coalesce(last_activity_at, created_at) desc' : $this->urgency())
            ->paginate(25)->withQueryString();

        return view('backend.ranger.tickets', ['tickets' => $tickets, 'f' => $f, 'view' => $view,
            'people' => User::whereIn('id', SupportTicket::whereNotNull('assigned_to')->select('assigned_to'))->orWhereIn('id', SupportTicketMessage::where('author', 'agent')->whereNotNull('user_id')->select('user_id'))->orderBy('name')->get(['id', 'name']), 'owner' => isset($f['owner']) ? User::find($f['owner']) : null,
            'customer' => isset($f['customer']) ? Customer::find($f['customer']) : null, 'manager' => RangerAgent::isManager($me), 'counts' => [
                'active' => SupportTicket::active()->count(), 'mine' => SupportTicket::active()->where('assigned_to', $me->id)->count(),
                'unassigned' => SupportTicket::active()->whereNull('assigned_to')->count(),
                'manager' => SupportTicket::active()->whereNotNull('manager_requested_at')->count(),
                'watching' => SupportTicket::whereHas('watchers', fn ($w) => $w->where('users.id', $me->id))->count(),
                'done' => SupportTicket::whereIn('status', ['solved', 'closed'])->count(), 'all' => SupportTicket::count(),
            ]]);
    }

    public function show(Request $request, SupportTicket $ticket): View
    {
        // Read receipts: the customer's messages are marked read the first time staff open the ticket (My Account shows it)
        if (! $request->session()->has('impersonator_id')) {
            $ticket->messages()->where('author', 'customer')->whereNull('read_at')->update(['read_at' => now(), 'read_by' => $request->user()->id]);
        }
        $ticket->load(['customer.plan', 'assignee', 'watchers', 'messages.user', 'messages.attachments', 'notes.user', 'attachments.user', 'managerRequester']);

        return view('backend.ranger.ticket', ['t' => $ticket, 'manager' => RangerAgent::isManager($request->user()),
            'agents' => RangerAgent::with('user')->where('active', true)->get()->sortBy('user.name')
                ->when(RangerAgent::companyOf($request->user()), fn ($c, $co) => $c->filter(fn ($a) => $a->user->company === $co))->values(),
            'agentOf' => RangerAgent::whereIn('user_id', array_filter([$ticket->assigned_to, ...$ticket->watchers->pluck('id')]))->get()->keyBy('user_id'),
            'history' => $ticket->customer_id ? SupportTicket::where('customer_id', $ticket->customer_id)->count() : 0]);
    }

    /** A reply to the customer (in My Account or by email) or a phone call logged with its direction and length; optionally a new status. */
    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'],
            'via' => ['nullable', Rule::in(array_keys(SupportTicketMessage::VIA))], 'direction' => ['nullable', 'in:in,out'], 'minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'status' => ['nullable', Rule::in(['open', 'waiting', 'solved'])],
            'macro_id' => ['nullable', 'integer'], 'topic' => ['nullable', Rule::in(array_keys(SupportTicket::TOPICS))]]);
        $this->mayWork($request, $ticket);
        $me = $request->user();
        if ($ticket->locked_by && $ticket->locked_by !== $me->id) {
            return back()->withInput()->withErrors(['body' => 'Replies are locked by '.($ticket->locker?->name ?? 'a Lead').'. Only they can reply to the customer.']);
        }
        // A macro was used: count it, and set the topic it names
        if (! empty($data['macro_id']) && ($macro = TicketMacro::for($me)->find($data['macro_id']))) {
            $macro->increment('uses');
            if (! empty($data['topic']) && $ticket->topic !== $data['topic']) {
                $ticket->forceFill(['topic' => $data['topic']])->save();
            }
        }
        $via = $data['via'] ?? 'portal';
        if ($via === 'email' && $me->signature) {
            $data['body'] = rtrim($data['body'])."\n\n".$me->signature;   // your Email Signature (Account → Settings)
        }
        $ticket->post('agent', $data['body'], $me, ['via' => $via] + match ($via) {
            'phone' => ['direction' => $data['direction'] ?? 'out', 'duration' => (int) ($data['minutes'] ?? 0) * 60, 'contact' => $ticket->customer?->phone],
            'email' => ['contact' => $ticket->email],
            default => [],
        });
        if (! $ticket->assigned_to) {
            $ticket->update(['assigned_to' => $me->id]);   // whoever answers first owns it
        }
        if ($status = $data['status'] ?? null) {
            $ticket->update(['status' => $status, 'solved_at' => $status === 'solved' ? now() : null]);
        }

        return back()->with('status', ['portal' => 'Reply sent', 'email' => 'Email sent', 'phone' => 'Phone call logged'][$via].(isset($status) ? ' · '.SupportTicket::STATUSES[$status][0] : ''));
    }

    /** A note on the ticket: an account Note (category, action, priority), staff only. Anyone on the ticket team can add one, whoever has the ticket. */
    public function addNote(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $categories = config('corral.note_categories');
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'category' => ['required', Rule::in(array_keys($categories))],
            'action' => ['required', 'string', Rule::in($categories[$request->input('category')] ?? [])],
            'priority' => ['required', Rule::in(config('corral.priorities'))],
        ]);
        $ticket->addNote($data['body'], $request->user(), $data['priority'], $data['category'], $data['action']);

        return redirect(route('ranger.tickets.show', $ticket).'#notes')->with('status', 'Note added (it\'s on the customer\'s account notes too)');
    }

    /** Add the description an older picture came in without (needed before it is shown) */
    public function describeAttachment(Request $request, SupportTicket $ticket, SupportTicketAttachment $attachment): RedirectResponse
    {
        abort_unless($attachment->support_ticket_id === $ticket->id && $attachment->isImage(), 404);
        $attachment->update(['description' => $request->validate(['description' => ['required', 'string', 'max:300']])['description']]);

        return back()->with('status', 'Description saved.');
    }

    /** One attachment: who sent it, when, on which message, with a preview for images, PDFs and text. */
    public function attachment(SupportTicket $ticket, SupportTicketAttachment $attachment): View
    {
        abort_unless($attachment->support_ticket_id === $ticket->id, 404);
        $attachment->load(['message.user', 'user']);
        $text = $attachment->isText() ? Str::limit((string) Storage::disk('local')->get($attachment->path), 20000) : null;

        return view('backend.ranger.attachment', ['t' => $ticket, 'a' => $attachment, 'text' => $text]);
    }

    /** The file itself: inline (for the preview) or as a download. */
    public function attachmentFile(Request $request, SupportTicket $ticket, SupportTicketAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->support_ticket_id === $ticket->id && Storage::disk('local')->exists($attachment->path), 404);

        return $request->boolean('inline') && ($attachment->isImage() || $attachment->isPdf())
            ? Storage::disk('local')->response($attachment->path, $attachment->name, ['Content-Type' => $attachment->mime])
            : Storage::disk('local')->download($attachment->path, $attachment->name);
    }

    /** Status, priority or assignee. */
    public function update(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(SupportTicket::STATUSES))],
            'priority' => ['nullable', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'assigned_to' => ['nullable', Rule::exists('ranger_agents', 'user_id')->where('active', true)],
        ]);
        $me = $request->user();
        // Someone who's out of office (Account → Availability) can't be given tickets until they're back
        if (($to = $data['assigned_to'] ?? null) && (int) $to !== $ticket->assigned_to && ($who = User::find($to))?->isOut()) {
            return back()->withErrors(['assigned_to' => $who->name.' is '.$who->availabilityLabel().'.']);
        }
        $changes = [];
        if ($s = $data['status'] ?? null) {
            $changes += ['status' => $s, 'solved_at' => in_array($s, ['solved', 'closed'], true) ? ($ticket->solved_at ?? now()) : null];
        }
        if ($p = $data['priority'] ?? null) {
            $changes['priority'] = $p;
        }
        if (array_key_exists('assigned_to', $data) && $data['assigned_to'] && (int) $data['assigned_to'] !== $ticket->assigned_to) {
            // Agents can pick a ticket up for themselves; handing one to someone else is for managers
            abort_unless((int) $data['assigned_to'] === $me->id || RangerAgent::isManager($me), 403, 'Only managers can assign tickets to someone else.');
            if ($co = RangerAgent::companyOf($me)) {
                abort_unless(User::whereKey($data['assigned_to'])->value('company') === $co, 403, 'You can only assign tickets to people from '.$co.'.');
            }
            $changes['assigned_to'] = (int) $data['assigned_to'];
            $ticket->post('system', $me->name.' assigned this to '.User::find($data['assigned_to'])->name.'.', $me);
        }
        if ($changes) {
            if (isset($changes['status']) && $changes['status'] !== $ticket->status) {
                $ticket->post('system', $me->name.' set the status to '.SupportTicket::STATUSES[$changes['status']][0].'.', $me);
            }
            $ticket->update($changes);
        }

        return back()->with('status', 'Ticket updated');
    }

    /** Managers: take the ticket over (it becomes yours; the agent who had it stays on as a watcher). */
    public function takeOver(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $me = $request->user();
        abort_unless(RangerAgent::isManager($me), 403);
        if ($ticket->assigned_to && $ticket->assigned_to !== $me->id) {
            $ticket->watchers()->syncWithoutDetaching([$ticket->assigned_to => ['joined_at' => now()]]);
        }
        $ticket->watchers()->detach($me->id);
        $from = $ticket->assignee?->name;
        $ticket->update(['assigned_to' => $me->id, 'status' => $ticket->status === 'new' ? 'open' : $ticket->status, 'manager_requested_at' => null]);
        $ticket->post('system', $me->name.' took over this ticket'.($from && $from !== $me->name ? ' from '.$from : '').'.', $me);

        return back()->with('status', 'You took over '.$ticket->number().'.');
    }

    /** Managers: join in (follow it and reply alongside the agent who owns it). */
    public function join(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $me = $request->user();
        abort_unless(RangerAgent::isManager($me), 403);
        if ($ticket->assigned_to !== $me->id) {
            $ticket->watchers()->syncWithoutDetaching([$me->id => ['joined_at' => now()]]);
            $ticket->post('system', $me->name.' joined in.', $me);
        }
        $ticket->update(['manager_requested_at' => null]);   // a manager is on it

        return back()->with('status', 'You joined '.$ticket->number().'. You can reply and add notes alongside '.($ticket->assignee?->name ?? 'the team').'.');
    }

    /** Agents: ask a manager to help (they see it on the dashboard and under Manager Requests). */
    public function askManager(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->mayWork($request, $ticket);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $ticket->update(['manager_requested_at' => now(), 'manager_requested_by' => $request->user()->id, 'manager_request_note' => $data['reason'] ?? null]);
        if (! empty($data['reason'])) {
            $ticket->addNote($data['reason'], $request->user(), 'Medium', 'Ticket', 'Manager Request');   // the why is a note, not a line in the conversation
        }

        return back()->with('status', 'A manager has been asked to help on '.$ticket->number().'.');
    }

    public function cancelManager(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->mayWork($request, $ticket);
        $ticket->update(['manager_requested_at' => null]);

        return back()->with('status', 'Manager request cancelled.');
    }

    public function leave(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $ticket->watchers()->detach($request->user()->id);
        $ticket->post('system', $request->user()->name.' left the ticket.', $request->user());

        return back()->with('status', 'You left '.$ticket->number().'.');
    }

    /** The owner, anyone who joined, a manager, or anyone picking up an unassigned ticket. */
    /** A Lead locks replies so only they can answer the customer (a touchy ticket); they or another Lead unlock it. */
    public function lock(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $me = $request->user();
        abort_unless($me->isLead() || RangerAgent::isManager($me), 403, 'Only a Lead can lock a ticket.');
        abort_if($ticket->locked_by && $ticket->locked_by !== $me->id && ! $me->isLead(), 403, 'Only a Lead can unlock someone else\'s lock.');
        $unlock = (bool) $ticket->locked_by;
        $ticket->forceFill($unlock ? ['locked_by' => null, 'locked_at' => null] : ['locked_by' => $me->id, 'locked_at' => now()])->save();
        $ticket->addNote($unlock ? 'Unlocked replies.' : 'Locked replies: only '.$me->name.' can reply to the customer.', $me);

        return back()->with('status', $unlock ? 'Replies unlocked. Anyone working the ticket can reply again.' : 'Replies locked. Only you can reply to the customer until you unlock it.');
    }

    private function mayWork(Request $request, SupportTicket $ticket): void
    {
        $me = $request->user();
        abort_unless(! $ticket->assigned_to || $ticket->assigned_to === $me->id || RangerAgent::isManager($me)
            || $ticket->watchers()->where('users.id', $me->id)->exists(), 403, 'This ticket belongs to '.$ticket->assignee?->name.'. Ask a manager to join you in.');
    }

    /** Urgent first, then high…, then the longest waiting. */
    private function urgency(): string
    {
        return "case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end, case status when 'new' then 0 when 'open' then 1 else 2 end, created_at asc";
    }

    /** Tickets worked by one team (by who they're assigned to). */
    private function teamTickets(string $team): Builder
    {
        return SupportTicket::whereIn('assigned_to', RangerAgent::where('team', $team)->select('user_id'));
    }

    /** Help articles that match what the staff member is typing (or the ticket subject), for the reply box */
    public function suggest(Request $request): JsonResponse
    {
        if (! Feature::on('article_suggestions')) {
            return response()->json([]);
        }
        $request->validate(['q' => ['nullable', 'string', 'max:2000']]);
        $q = mb_strtolower((string) $request->query('q'));
        $stop = ['the', 'and', 'for', 'you', 'your', 'our', 'with', 'this', 'that', 'have', 'has', 'was', 'are', 'can', 'not', 'but', 'what', 'how', 'why', 'when', 'from', 'about', 'will', 'just', 'please', 'thanks', 'thank', 'hi', 'hello'];
        $words = collect(preg_split('/[^\p{L}\p{N}]+/u', $q))->filter(fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, $stop, true))->unique()->take(40);
        if ($words->isEmpty()) {
            return response()->json([]);
        }
        $pages = Page::where('status', 'Published')->where(fn ($w) => collect(config('corral.article_rating_prefixes'))->each(fn ($p) => $w->orWhere('path', 'like', $p.'%')))->get(['id', 'path', 'title', 'meta_description']);

        return response()->json($pages->map(function ($p) use ($words) {
            $title = mb_strtolower($p->title);
            $meta = mb_strtolower((string) $p->meta_description);
            $score = $words->sum(fn ($w) => (str_contains($title, $w) ? 2 : 0) + (str_contains($meta, $w) ? 1 : 0)
                + (mb_strlen($w) >= 5 && str_contains($title, mb_substr($w, 0, 5)) ? 1 : 0));

            return ['title' => $p->title, 'url' => url($p->path), 'score' => $score];
        })->where('score', '>', 0)->sortByDesc('score')->take(5)->values()->map(fn ($r) => ['title' => $r['title'], 'url' => $r['url']]));
    }
}
