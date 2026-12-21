<?php

namespace App\Jobs;

use App\Enums\AccountDeletionStatus;
use App\Models\User;
use App\Services\Customer\AccountDeletionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessAccountDeletionJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $userId)
    {
        $this->onQueue('account-deletion');
    }

    public function uniqueId(): string
    {
        return 'account-deletion-'.$this->userId;
    }

    public function handle(AccountDeletionService $service): void
    {
        $service->process($this->userId);
    }

    public function failed(?Throwable $exception): void
    {
        $user = User::withTrashed()->find($this->userId);
        if ($user === null) {
            return;
        }

        if ($user->deletion_status === AccountDeletionStatus::Completed) {
            return;
        }

        $user->forceFill([
            'deletion_status' => AccountDeletionStatus::Failed,
            'deletion_failure_reason' => 'processing_failed',
        ])->save();
    }
}
