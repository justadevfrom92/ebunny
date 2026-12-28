<?php

namespace App\Console\Commands;

/**
 * Charge AutoPay drafts. When connected to the card processor, skip customers where
 * App\Support\BillingChoices::autopaySkipped($c, $due) is true (they chose to pay that bill another way).
 */
class ProcessAutopay extends TrackedCommand
{
    protected $signature = 'et:autopay {--user= : ID of the admin who ran it}';

    protected $description = 'Charge AutoPay drafts';

    protected function work(): array
    {
        return $this->needsIntegration('stripe', 'Charge AutoPay drafts');
    }
}
