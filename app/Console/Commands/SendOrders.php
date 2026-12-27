<?php

namespace App\Console\Commands;

class SendOrders extends TrackedCommand
{
    protected $signature = 'et:send-orders {--user= : ID of the admin who ran it}';

    protected $description = 'Send submitted orders to the utility';

    /**
     * When the utility connection is built: skip any account where SignupReview::holds($customer) is true
     * (Corral → Sign-up Review), and any marked "Not sending" there.
     */
    protected function work(): array
    {
        return $this->needsIntegration('utilibill', 'Send submitted orders to the utility');
    }
}
