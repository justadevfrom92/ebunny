<?php

namespace App\Support;

use App\Models\Customer;

/**
 * Hardship hold on one account (a hospital stay, a military deployment…): until its end date the past-due steps
 * (reminders, disconnect notice, disconnect review) are paused, and disconnection can't be on or before that date.
 * Set by a Lead (Corral account action "Hardship Hold"); reasons and the longest hold are in config billing.hardship.
 */
class Hardship
{
    public const REASONS = ['hospital' => 'Hospital stay', 'military' => 'Military deployment', 'other' => 'Other hardship'];

    public static function active(Customer $c): bool
    {
        return $c->hardship_reason && $c->hardship_until && $c->hardship_until->gte(today());
    }
}
