<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ranger → Bad Ratings: a ticket the customer rated bad, waiting for a Lead to follow up */
class RatingFollowup extends Model
{
    protected $guarded = ['id'];

    public const OUTCOMES = ['called' => 'Called the customer', 'emailed' => 'Emailed the customer', 'fixed' => 'Fixed what went wrong', 'coached' => 'Coached the staff member', 'no_reach' => 'Could not reach them'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** A bad rating opens one follow-up and lets the Leads know */
    public static function open(SupportTicket $t): self
    {
        $f = self::firstOrCreate(['support_ticket_id' => $t->id], ['status' => 'open']);
        if ($f->wasRecentlyCreated) {
            AdminNotification::notify(User::where('active', true)->get()->filter(fn ($u) => $u->isLead() && array_key_exists('ranger', $u->apps())), 'bad_rating',
                'Bad rating on '.$t->number(), $t->name.($t->rating_comment ? ': '.$t->rating_comment : ''), route('ranger.bad-ratings'));
        }

        return $f;
    }
}
