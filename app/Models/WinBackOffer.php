<?php

namespace App\Models;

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
        return 'Hi '.($c->first_name ?: 'there').', we miss having you with us. '.$this->offer
            .($this->promo_code ? ' Use code '.$this->promo_code.' when you sign up.' : '')
            .' Come back any time: '.url('/plans.html');
    }
}
