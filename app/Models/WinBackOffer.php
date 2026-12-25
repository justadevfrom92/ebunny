<?php

namespace App\Models;

use App\Support\CustomerText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A win-back email: the offer former customers get this many days after they leave (Rodeo → Win-Back Emails). */
class WinBackOffer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The email they get */
    public function message(Customer $c): string
    {
        $es = CustomerText::lang($c) === 'es' && $this->offer_es;

        return CustomerText::get($c, 'win_back', ['offer' => $es ? $this->offer_es : $this->offer,
            'code' => $this->promo_code ? CustomerText::get($c, 'win_back_code', ['code' => $this->promo_code]) : '', 'url' => url('/plans.html')]);
    }
}
