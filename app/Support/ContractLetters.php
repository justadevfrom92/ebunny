<?php

namespace App\Support;

use App\Models\ContractLetter;
use App\Models\PlanTerm;
use Illuminate\Database\Eloquent\Builder;

/**
 * Contract end letters (Corral → Contract Letters): a printed letter for customers we can't reach by email (no email,
 * or paper billing), config corral.contract_letter_days before their contract ends. Tracked from printed to mailed.
 */
class ContractLetters
{
    /** Current contracts ending within the window, for customers who need paper, without a letter yet */
    public static function due(): Builder
    {
        return PlanTerm::with(['customer', 'plan'])->where('status', 'current')
            ->whereBetween('contract_end', [today(), today()->addDays(config('corral.contract_letter_days'))])
            ->whereHas('customer', fn ($c) => $c->where('status', 'Good - On Flow')->where(fn ($w) => $w->whereNull('email')->orWhere('email', '')->orWhere('paperless', false)))
            ->whereDoesntHave('customer.planTerms', fn ($p) => $p->where('status', 'pending'))
            ->whereNotIn('id', ContractLetter::select('plan_term_id'));
    }
}
