<?php

namespace App\Console\Commands;

use App\Enums\BatchStatus;
use App\Enums\TopUpCardStatus;
use App\Models\Batch;
use App\Models\TopUpCard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireTopUpCards extends Command
{
    protected $signature = 'top-up-cards:expire';

    protected $description = 'Mark overdue top-up cards and batches as expired.';

    public function handle(): int
    {
        $today = today()->toDateString();
        [$expiredCardCount, $expiredBatchCount] = DB::transaction(function () use ($today): array {
            $expiredBatchCount = Batch::query()
                ->where('status', BatchStatus::Active->value)
                ->whereDate('expires_at', '<', $today)
                ->update(['status' => BatchStatus::Expired->value]);
            $expiredCardCount = TopUpCard::query()
                ->whereIn('status', [TopUpCardStatus::Active->value, TopUpCardStatus::Pending->value])
                ->where(function ($query) use ($today): void {
                    $query
                        ->whereDate('expires_at', '<', $today)
                        ->orWhereHas('batch', fn($batch) => $batch->where('status', BatchStatus::Expired->value));
                })
                ->update(['status' => TopUpCardStatus::Expired->value]);
            return [$expiredCardCount, $expiredBatchCount];
        });

        $this->info("Marked {$expiredCardCount} top-up card(s) and {$expiredBatchCount} batch(es) as expired.");

        return self::SUCCESS;
    }
}
