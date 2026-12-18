<?php

namespace App\Events;

use App\Enums\FinancialSummaryScanType;
use Illuminate\Foundation\Events\Dispatchable;

class FinancialSummaryFinished
{
    use Dispatchable;

    public function __construct(
        public readonly int $snapshotId,
        public readonly FinancialSummaryScanType $type,
        public readonly bool $completed,
    ) {}
}
