<?php

namespace App\Models;

use App\Enums\FinancialSummaryScanType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'requested_by',
    'type',
    'window_start',
    'window_end',
    'status',
    'results',
    'error',
    'checked_at',
])]
class FinancialSummarySnapshot extends Model
{
    protected function casts(): array
    {
        return [
            'type' => FinancialSummaryScanType::class,
            'results' => 'array',
            'window_start' => 'datetime',
            'window_end' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }
}
