<?php

namespace App\Models;

use App\Models\Concerns\RecordsHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A simple website page for one campaign (Rodeo → Landing Pages), at /go/{slug}. */
class CampaignLanding extends Model
{
    use RecordsHistory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'visits' => 'integer'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function url(): string
    {
        return url('/go/'.$this->slug);
    }

    /** Where the button goes: sign-up, carrying the MSID and promo code */
    public function signupUrl(): string
    {
        $q = array_filter(['msid' => $this->msid, 'promo' => $this->promo_code]);

        return url('/checkout').($q ? '?'.http_build_query($q) : '');
    }

    /** Sign-ups that came through the page's MSID since it was made */
    public function signups(): int
    {
        return $this->msid ? Customer::where('msid', $this->msid)->where('created_at', '>=', $this->created_at)->count() : 0;
    }
}
