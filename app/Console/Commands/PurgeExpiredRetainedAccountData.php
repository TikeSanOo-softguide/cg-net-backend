<?php

namespace App\Console\Commands;

use App\Services\Customer\AccountDeletionService;
use Illuminate\Console\Command;

class PurgeExpiredRetainedAccountData extends Command
{
    protected $signature = 'account-deletion:purge-expired';

    protected $description = 'Further redact retained records after a verified retention period. No-op until retention days are configured.';

    public function handle(AccountDeletionService $service): int
    {
        $purged = $service->purgeExpiredRetention();

        if ($purged === null) {
            $this->comment('Retention periods are not configured. No records were purged.');

            return self::SUCCESS;
        }

        $this->info("Redacted {$purged} retained record group(s).");

        return self::SUCCESS;
    }
}
