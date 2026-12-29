<?php

namespace App\Support;

use App\Models\AiConversation;
use App\Models\BillCheck;
use App\Models\BillDispute;
use App\Models\Callback;
use App\Models\ContactLog;
use App\Models\ContactMessage;
use App\Models\CrmActivity;
use App\Models\HandoffNote;
use App\Models\Heartbeat;
use App\Models\HelpGapItem;
use App\Models\HelpGapRun;
use App\Models\JobRun;
use App\Models\LeadApproval;
use App\Models\LedgerEntry;
use App\Models\MaintenanceWindow;
use App\Models\MeterPhoto;
use App\Models\OrderRejection;
use App\Models\PaymentPlan;
use App\Models\RatingFollowup;
use App\Models\Refund;
use App\Models\ReportRun;
use App\Models\SignupReview;
use App\Models\SiteNotice;
use App\Models\StarEntry;
use App\Models\SupportTicket;
use App\Models\UnmatchedPayment;
use App\Models\WorkItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/** Builds an app's sidebar (from config('admin.apps.<key>.menu') or a custom app's links) for the admin layout. */
class AdminMenu
{
    /** App key of the current page, from the route name ("corral.customers.show" → "corral"). */
    public static function currentApp(): ?string
    {
        if (Route::currentRouteName() === 'custom.show') {
            return request()->route('appKey');
        }
        $key = Str::before((string) Route::currentRouteName(), '.');
        if (config()->has('admin.apps.'.$key)) {
            return $key;
        }
        // Your notifications, My Files and Settings live in their own Account area
        if (self::isAccountPage()) {
            return 'account';
        }

        // Pages that belong to no one app (My Files): show the sidebar of the app the page asks for
        // (a file's own app), else the app you were last in, else the first one you can open
        $user = auth()->user();
        foreach ([request()->attributes->get('menu_app'), session('admin.last_app')] as $want) {
            if ($want && config()->has('admin.apps.'.$want) && $user?->hasPerm($want)) {
                return $want;
            }
        }

        return $user ? collect(array_keys(config('admin.apps')))->first(fn ($k) => $user->hasPerm($k)) : null;
    }

    /** The app whose menu the left side shows on your own Account pages: the app you were last in, else the first you can open */
    public static function sideApp(): ?string
    {
        $user = auth()->user();
        $last = session('admin.last_app');
        if ($last && config()->has('admin.apps.'.$last) && $user?->hasPerm($last)) {
            return $last;
        }

        return $user ? collect(array_keys(config('admin.apps')))->first(fn ($k) => $user->hasPerm($k)) : null;
    }

    /** Notifications, My Files and Settings (the user menu's pages). */
    public static function isAccountPage(): bool
    {
        return Str::is(['admin.files', 'admin.files.*', 'admin.notifications.*', 'admin.settings', 'admin.settings.*', 'admin.account.*', 'admin.scheduled-exports', 'admin.scheduled-exports.*', 'admin.guide', 'admin.guide.*', 'admin.training', 'admin.training.*', 'admin.schedule', 'admin.schedule.*', 'admin.quiz', 'admin.quiz.*', 'admin.coaching', 'admin.coaching.*'], (string) Route::currentRouteName());
    }

    /** The app's name and home page, for the sidebar and the breadcrumbs (also for the Account area). */
    public static function appInfo(?string $app): array
    {
        if ($app === 'account') {
            return ['name' => config('admin.account.name'), 'home' => route(config('admin.account.home'))];
        }
        $a = AdminApps::get($app) ?? ['name' => 'Admin'];
        $home = config("admin.apps.$app.home");

        return ['home' => $home ? route($home) : ($app ? route('custom.show', ['appKey' => $app]) : route('admin.launcher'))] + $a;
    }

    /** Remember the app you're in, for pages that belong to no app. */
    public static function remember(?string $app): void
    {
        if ($app && config()->has('admin.apps.'.$app) && session('admin.last_app') !== $app) {
            session(['admin.last_app' => $app]);
        }
    }

    /** @return array<string, array<int, array{label: string, url: string, active: bool, badge: int|null}>> */
    public static function sections(string $app): array
    {
        $current = (string) Route::currentRouteName();
        $sections = [];

        // Apps created from the launcher: plain links, none of them is the current page
        if ($app !== 'account' && ! config()->has("admin.apps.$app")) {
            foreach (AdminApps::get($app)['menu'] ?? [] as $heading => $items) {
                foreach ($items as $it) {
                    $sections[$heading][] = $it + ['active' => false, 'badge' => null];
                }
            }

            return $sections;
        }

        foreach ($app === 'account' ? config('admin.account.menu') : config("admin.apps.$app.menu") as $heading => $items) {
            if ($items === 'reference_tables') {
                $items = collect(config('admin.reference_tables'))->filter(fn ($t) => ($t[2] ?? 'sheriff') === $app)
                    ->map(fn ($t, $key) => [$t[0], $app.'.data.show', null, ['table' => $key]])->sortBy(0)->values()->all();
            }
            if ($items === 'integrations') {
                $items = [['All APIs', 'sheriff.integrations.index'], ...collect(config('admin.integrations'))
                    ->map(fn ($i, $key) => [$i['name'], 'sheriff.integrations.show', null, ['integration' => $key]])->values()->all()];
            }
            if ($items === 'queues') {
                $items = [['All Exceptions', 'corral.queues.index', 'queues'], ...collect(config('admin.queues'))
                    ->map(fn ($q, $key) => [$q[0], 'corral.queues.show', 'queue:'.$key, ['queue' => $key]])->values()->all()];
            }
            foreach ($items as $item) {
                // Items marked 'leads' are for Leads (and admins) only
                if (($item[4] ?? null) === 'leads' && ! (auth()->user()?->isLead() || auth()->user()?->can('configure'))) {
                    continue;
                }
                $params = $item[3] ?? [];
                $sections[$heading][] = [
                    'label' => $item[0],
                    'route' => $item[1],
                    'url' => route($item[1], $params),
                    'exact' => $current === $item[1] && collect($params)->every(fn ($v, $k) => (string) request()->route($k) === (string) $v),
                    'badge' => isset($item[2]) ? self::badge($item[2]) : null,
                ];
            }
        }

        // Highlight the exact item, or else the item from the same area (customers.show → customers.index)
        $hasExact = collect($sections)->flatten(1)->contains('exact', true);
        $area = Str::beforeLast($current, '.');
        $area = config('admin.menu_parents', [])[$area] ?? $area; // pages whose list lives under another name
        // (or rodeo.templates.edit → rodeo.templates); only the first match is highlighted
        $found = false;
        foreach ($sections as &$items) {
            foreach ($items as &$it) {
                $it['active'] = ! $found && ($hasExact ? $it['exact']
                    : (Str::beforeLast($it['route'], '.') === $area && Str::endsWith($it['route'], '.index')) || $it['route'] === $area);
                $found = $found || $it['active'];
            }
        }

        return $sections;
    }

    public static function badge(string $key): ?int
    {
        $n = match (true) {
            str_starts_with($key, 'queue:') => self::queueCounts()[substr($key, 6)] ?? 0,
            $key === 'queues' => WorkItem::open()->count(),
            $key === 'sms' => self::unansweredTexts(),
            $key === 'messages' => ContactMessage::open()->count(),
            $key === 'failed_jobs' => self::failedJobs(),
            $key === 'unread_notifications' => auth()->user()?->adminNotifications()->whereNull('read_at')->count() ?? 0,
            $key === 'health_problems' => collect(Heartbeat::latest('checked_at')->latest('id')->value('results') ?? [])->filter(fn ($r) => ($r[0] ?? 'ok') === 'bad')->count(),
            $key === 'ranger_unassigned' => SupportTicket::active()->whereNull('assigned_to')->count(),
            $key === 'etl_failed' => collect(array_keys(config('walker.etl')))->filter(fn ($k) => JobRun::where('command', 'etl:'.$k)->latest('started_at')->value('status') === 'Failed')->count(),
            $key === 'report_problems' => ReportRun::inState('problem')->count(),
            $key === 'ai_waiting' => AiConversation::where('status', 'waiting')->count(),
            $key === 'my_work' => self::myWork(),
            $key === 'maintenance_on' => MaintenanceWindow::current() ? 1 : 0,
            $key === 'site_notice_on' => SiteNotice::current() ? 1 : 0,
            $key === 'approvals_pending' => LeadApproval::pending()->count(),
            $key === 'callbacks_due' => Callback::due()->count(),
            $key === 'meter_photos_new' => MeterPhoto::where('status', 'new')->count(),
            $key === 'service_orders_stuck' => ServiceOrder::stuckCount(),
            $key === 'website_problems' => DB::table('link_checks')->where(fn ($q) => $q->where('status', '>=', 400)->orWhereNull('status')->orWhereNotNull('error'))->distinct()->count('url') + count(ImageText::report()),
            $key === 'help_gaps_open' => (int) HelpGapItem::where('status', 'open')->where('help_gap_run_id', HelpGapRun::orderByDesc('month')->value('id'))->count(),
            $key === 'rejections_open' => OrderRejection::where('status', 'open')->count(),
            $key === 'bad_ratings_open' => RatingFollowup::where('status', 'open')->count(),
            $key === 'exports_waiting' => ReportRun::where('approval', 'waiting')->count(),
            $key === 'bill_checks_open' => BillCheck::where('status', 'checking')->count(),
            $key === 'unmatched_open' => UnmatchedPayment::where('status', 'open')->count(),
            $key === 'signup_reviews_open' => SignupReview::where('status', 'open')->count(),
            $key === 'efl_mismatches' => EflCheck::rows()->where('status', 'mismatch')->count(),
            $key === 'bills_bounced' => BillDelivery::bounced(60)->count(),
            $key === 'disputes_open' => BillDispute::where('status', 'open')->count(),
            $key === 'plans_missed' => PaymentPlan::where('status', 'missed')->count(),
            $key === 'ledger_pending' => LedgerEntry::where('status', 'pending')->count(),
            $key === 'refunds_pending' => Refund::whereIn('status', ['requested', 'approved'])->count(),
            $key === 'crm_due' => CrmActivity::whereNotNull('due_on')->whereNull('done_at')->where('due_on', '<=', today())->count(),
            $key === 'redemptions_open' => StarEntry::whereNotNull('reward_offer_id')->where('fulfillment', 'pending')->count(),
            default => 0,
        };

        return $n ?: null;
    }

    /** Your open tickets, follow-ups due and (Leads) approvals waiting: the number by My Work. */
    private static function myWork(): int
    {
        $u = auth()->user();
        if (! $u) {
            return 0;
        }

        return ($u->hasPerm('ranger') ? SupportTicket::active()->where('assigned_to', $u->id)->count() : 0)
            + ($u->hasPerm('corral') ? CrmActivity::where('user_id', $u->id)->whereNotNull('due_on')->whereNull('done_at')->where('due_on', '<=', today())->count() : 0)
            + ($u->hasPerm('corral') && $u->isLead() ? LeadApproval::pending()->count() : 0)
            + ($u->hasPerm('corral') ? Callback::due()->where('claimed_by', $u->id)->count() : 0)
            + HandoffNote::for($u)->count();
    }

    /** Open work items per queue, counted once per request. */
    private static function queueCounts(): array
    {
        return once(fn () => WorkItem::open()->selectRaw('queue, count(*) as n')->groupBy('queue')->pluck('n', 'queue')->all());
    }

    /** Customers whose latest text is from them (waiting on a reply). */
    public static function unansweredTexts(): int
    {
        $latest = ContactLog::where('channel', 'SMS')->selectRaw('max(id)')->groupBy('customer_id');

        return ContactLog::whereIn('id', $latest)->where('direction', 'in')->count();
    }

    /** Number of jobs whose most recent run failed. */
    public static function failedJobs(): int
    {
        return collect(array_keys(config('admin.jobs')))
            ->filter(fn ($cmd) => JobRun::where('command', $cmd)->latest('started_at')->value('status') === 'Failed')
            ->count();
    }
}
