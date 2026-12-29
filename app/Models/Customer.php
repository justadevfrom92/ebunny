<?php

namespace App\Models;

use App\Models\Concerns\RecordsHistory;
use App\Support\EmailChangeNotice;
use App\Support\SurveyEmails;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** A customer account. Customers sign in to My Account with this model (guard "customer"). */
class Customer extends Authenticatable
{
    use RecordsHistory;

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    /** The day an account's status becomes a leaving one (dropped, moved out, cancelled, disconnected) starts its closing checklist */
    protected static function booted(): void
    {
        static::saving(function (Customer $c) {
            if ($c->isDirty('status')) {
                $leaving = in_array($c->status, SurveyEmails::LEAVING, true);
                $c->closed_on = $leaving ? ($c->closed_on ?? today()) : null;
            }
            // A new email or phone number clears "not reaching them" (My Account asks for a new one until then)
            if ($c->exists && $c->isDirty('email') && ! $c->isDirty('email_bounced_at')) {
                $c->email_bounced_at = null;
            }
            if ($c->exists && $c->isDirty('phone') && ! $c->isDirty('phone_bad_at')) {
                $c->phone_bad_at = null;
                $c->phone_bad_reason = null;
            }
        });
        // A changed email: tell the old address, so a takeover can't happen quietly
        static::updated(function (Customer $c) {
            $old = $c->getOriginal('email');
            if ($c->wasChanged('email') && $old && mb_strtolower($old) !== mb_strtolower((string) $c->email)) {
                EmailChangeNotice::send($c, $old);
            }
        });
    }

    /** On the low-income discount on this day: certified and not expired */
    public function lowIncomeOn(?Carbon $day = null): bool
    {
        $day ??= today();

        return $this->low_income_certified_on && $this->low_income_certified_on->lte($day) && (! $this->low_income_expires_on || $this->low_income_expires_on->gte($day));
    }

    protected function casts(): array
    {
        return ['credit_since' => 'date', 'credit_checked_at' => 'datetime', 'credit_offer_sent_at' => 'datetime', 'email_bounced_at' => 'datetime', 'phone_bad_at' => 'datetime', 'records_hold_at' => 'datetime', 'anonymized_at' => 'datetime', 'holiday_notified_for' => 'date', 'hardship_until' => 'date', 'budget_amount' => 'float', 'budget_alerted_for' => 'date', 'autopay_nudged_at' => 'datetime', 'contact_prefs' => 'array', 'peak_alerts' => 'boolean', 'due_reminder_days' => 'integer', 'due_reminded_for' => 'date', 'prepaid' => 'boolean', 'prepaid_alert_days' => 'integer', 'prepaid_alerted_at' => 'datetime', 'paperless_credited_at' => 'datetime', 'closed_on' => 'date', 'closing_checks' => 'array', 'low_income_certified_on' => 'date', 'low_income_expires_on' => 'date', 'low_income_reminded_on' => 'date', 'bill_shock_on' => 'date', 'spike_alert' => 'boolean', 'spike_alerted_on' => 'date', 'written_off_at' => 'datetime', 'collections_at' => 'datetime', 'collections_exported_at' => 'datetime',
            'autopay' => 'boolean', 'paperless' => 'boolean', 'peak_perks' => 'boolean',
            'balance' => 'float', 'stars' => 'integer', 'start_date' => 'date',
            'requested_start' => 'date', 'actual_start' => 'date', 'due_date' => 'date', 'autopay_skip_due' => 'date', 'paperless_pending_at' => 'datetime', 'marketing_opt_in' => 'boolean',
            'authorized_users' => 'array', 'linked_accounts' => 'array',
            'password' => 'hashed', 'deposit_due' => 'float',
            'usage_alert' => 'boolean', 'usage_alerted_on' => 'date', 'text_start_hour' => 'integer', 'text_end_hour' => 'integer', 'bill_due_day' => 'integer', 'balanced_amount' => 'decimal:2', 'balanced_since' => 'date',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'account';
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('paid_on');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class)->latest();
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class)->latest('billed_on');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class)->latest()->latest('id');
    }

    public function flags(): HasMany
    {
        return $this->hasMany(CustomerFlag::class)->whereNull('removed_at')->oldest();
    }

    /** The locks (config corral.flag_locks) this account's flags put on it for $user (none for a Lead). */
    public function locksFor(User $user): array
    {
        return $user->isLead() ? [] : collect(config('corral.flag_locks'))->only($this->flags->pluck('flag')->all())->values()->all();
    }

    /** Account actions that go to a Lead for approval when $user does them on this account (e.g. Friends & Family). */
    public function lockedActionsFor(User $user): array
    {
        $leadOnly = $user->isLead() ? [] : config('corral.lead_only_actions', []);

        return collect($this->locksFor($user))->flatMap(fn ($lock) => $lock['actions'])->merge($leadOnly)->unique()->values()->all();
    }

    /** Can $user delete a pending credit or charge on this account without a Lead's approval? */
    public function canDeleteLedger(User $user): bool
    {
        return ! collect($this->locksFor($user))->contains(fn ($lock) => $lock['ledger_delete'] ?? false);
    }

    public function products(): HasMany
    {
        return $this->hasMany(CustomerProduct::class)->whereNull('removed_at')->oldest();
    }

    public function ledger(): HasMany
    {
        return $this->hasMany(LedgerEntry::class)->latest();
    }

    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PaymentMethod::class)->latest();
    }

    public function planTerms(): HasMany
    {
        return $this->hasMany(PlanTerm::class)->orderBy('ordered_at')->orderBy('id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(ServiceAddress::class)->orderBy('ordered_at');
    }

    public function ercotTransactions(): HasMany
    {
        return $this->hasMany(ErcotTransaction::class)->orderBy('created_at');
    }

    public function queueLogs(): HasMany
    {
        return $this->hasMany(QueueLog::class)->orderBy('entered_at')->orderBy('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(CustomerFile::class)->oldest();
    }

    public function contactLogs(): HasMany
    {
        return $this->hasMany(ContactLog::class)->latest();
    }

    public function starEntries(): HasMany
    {
        return $this->hasMany(StarEntry::class)->latest()->latest('id');
    }

    /**
     * Star history, newest first: stars earned and spent, plus monthly drawing entries (no stars;
     * the drawing is a free offer). Each row: at, reason, stars (null for an entry), drawing (bool).
     */
    public function starHistory(?int $limit = null): Collection
    {
        $stars = $this->starEntries()->when($limit, fn ($q) => $q->limit($limit))->get()
            ->map(fn ($s) => (object) ['record' => 'star_entry', 'id' => $s->id, 'at' => $s->created_at, 'reason' => $s->reason, 'stars' => $s->stars, 'drawing' => false]);
        $entries = HistoryItem::where('customer_id', $this->id)->where('model', 'ItemDrawingEntry_model')->latest()->when($limit, fn ($q) => $q->limit($limit))->get()
            ->map(fn ($h) => (object) ['record' => 'history_item', 'id' => $h->id, 'at' => $h->created_at, 'reason' => 'Monthly drawing entry — '.$h->created_at->format('F Y'), 'stars' => null, 'drawing' => true]);

        return $stars->concat($entries)->sortByDesc(fn ($r) => $r->at->timestamp)->values()->when($limit, fn ($c) => $c->take($limit));
    }

    public function apiLogs(): HasMany
    {
        return $this->hasMany(ApiLog::class)->latest('created_at');
    }

    public function phonecalls(): HasMany
    {
        return $this->hasMany(Phonecall::class)->latest('started_at');
    }

    public function scheduledPayments(): HasMany
    {
        return $this->hasMany(ScheduledPayment::class)->orderBy('pay_at');
    }

    /**
     * The properties (service accounts) this My Account login can switch between: itself plus its
     * linked accounts. A business with several locations has one per location.
     */
    public function properties(): Collection
    {
        return collect([$this])->merge(self::whereIn('account', $this->linked_accounts ?? [])->where('id', '!=', $this->id)->orderBy('address')->get());
    }

    /** "123 Main St, Austin" — how a property is named in the switcher. */
    public function propertyLabel(): string
    {
        return trim(($this->address ?: 'Account '.$this->account).($this->unit ? ' #'.$this->unit : '').($this->city ? ', '.$this->city : ''));
    }

    public function hasProduct(string $name): bool
    {
        return $this->products()->where('product', $name)->exists();
    }

    /** Queues the account is in now (queue log rows not yet exited). */
    public function currentQueues()
    {
        return $this->queueLogs()->whereNull('exited_at')->get();
    }

    /** Recompute the stars balance from the ledger. */
    public function syncStars(): void
    {
        $this->forceFill(['stars' => (int) round($this->starEntries()->sum('stars'))])->saveQuietly();
    }

    /** Pill color for the status, from config('admin.customer_statuses'). */
    public function statusTone(): string
    {
        return config('admin.customer_statuses.'.$this->status, '');
    }

    public function winBackSends(): HasMany
    {
        return $this->hasMany(WinBackSend::class);
    }

    /** Friends who signed up with this customer's referral code */
    /** Refer-a-Friend credits paid for friends this customer referred */
    public function referralPayouts(): HasMany
    {
        return $this->hasMany(ReferralPayout::class, 'referrer_id');
    }

    public function referredFriends(): HasMany
    {
        return $this->hasMany(Customer::class, 'referred_by', 'referral_code');
    }

    /** Who referred them */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'referred_by', 'referral_code');
    }

    public function tags(): HasMany
    {
        return $this->hasMany(CustomerTag::class)->orderBy('tag');
    }

    public function paymentPlans(): HasMany
    {
        return $this->hasMany(PaymentPlan::class)->latest('id');
    }

    /** The account this duplicate was merged into */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'merged_into_id');
    }

    /** Notes pinned to the top of the account, newest pin first */
    public function pinnedNotes(): HasMany
    {
        return $this->hasMany(Note::class)->whereNotNull('pinned_at')->latest('pinned_at');
    }

    public function estate(): HasOne
    {
        return $this->hasOne(CustomerEstate::class);
    }

    public function rejections(): HasMany
    {
        return $this->hasMany(OrderRejection::class);
    }
}
