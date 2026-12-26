<?php

namespace App\Console\Commands;

use App\Services\Billing;
use App\Services\Paystack;
use Illuminate\Console\Command;

/** Checks our plan payments against Paystack's once a day (DECISIONS 134). */
class ReconcilePayments extends Command
{
    protected $signature = 'hatua:reconcile-payments';

    protected $description = 'Check recent plan payments with Paystack and settle any we missed';

    public function handle(): int
    {
        if (! Paystack::configured()) {
            $this->info('Paystack is not set up: nothing to check.');

            return self::SUCCESS;
        }
        $n = Billing::reconcile();
        $this->info("Checked {$n['checked']}: {$n['settled']} settled, {$n['reversed']} reversed, {$n['unknown']} without an answer.");

        return self::SUCCESS;
    }
}
