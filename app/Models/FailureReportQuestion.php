<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'failure_type',
    'question_en',
    'question_my',
    'question_zh',
    'field_type',
    'options',
    'is_required',
    'sort_order',
    'is_active',
])]
class FailureReportQuestion extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_required' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @param  Builder<FailureReportQuestion>  $query
     * @return Builder<FailureReportQuestion>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<FailureReportQuestion>  $query
     * @return Builder<FailureReportQuestion>
     */
    public function scopeForFailureType(Builder $query, ?string $failureType): Builder
    {
        return $query->where(function (Builder $query) use ($failureType): void {
            $query->whereNull('failure_type');

            if ($failureType !== null) {
                $query->orWhere('failure_type', $failureType);
            }
        });
    }

    /**
     * @param  Builder<FailureReportQuestion>  $query
     * @return Builder<FailureReportQuestion>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
