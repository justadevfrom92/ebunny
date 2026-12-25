<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A partner's commission for one month, recorded when it's paid (Corral → CRM → Commissions) */
class CommissionPayment extends Model
{
    protected $guarded = ['id'];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(CrmPartner::class, 'crm_partner_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
