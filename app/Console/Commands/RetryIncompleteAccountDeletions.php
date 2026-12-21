<?php

namespace App\Console\Commands;

use App\Services\Customer\AccountDeletionService;
use Illuminate\Console\Command;

class RetryIncompleteAccountDeletions extends Command
{
    protected $signature = 'account-deletion:retry';

    protected $description = 'Retry pending, processing, or failed account deletions without restoring personal data.';

    public function handle(AccountDeletionService $service): int
    {
        $retried = $service->retryIncompleteDeletions();
        $this->info("Queued {$retried} incomplete account deletion(s).");

        return self::SUCCESS;
    }
}
