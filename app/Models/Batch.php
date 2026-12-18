<?php

namespace App\Models;

use App\Enums\BatchStatus;
use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'batch_no',
    'total_value',
    'quantity',
    'status',
    'expires_at',
    'metadata',
])]
class Batch extends Model
{
    /** @use HasFactory<BatchFactory> */
    use HasFactory;

    protected $table = 'batches';

    protected function casts(): array
    {
        return [
            'total_value' => 'integer',
            'quantity' => 'integer',
            'expires_at' => 'date',
            'status' => BatchStatus::class,
            'metadata' => 'array',
        ];
    }

    public function topUpCards(): HasMany
    {
        return $this->hasMany(TopUpCard::class);
    }

    public function effectiveStatus(): BatchStatus
    {
        if ($this->status === BatchStatus::Active && $this->expires_at?->lt(today())) {
            return BatchStatus::Expired;
        }

        return $this->status;
    }

    /**
     * @param  Builder<Batch>  $query
     * @return Builder<Batch>
     */
    public function scopeWhereEffectiveStatus(Builder $query, BatchStatus $status): Builder
    {
        if ($status === BatchStatus::Expired) {
            return $query->where(function (Builder $query): void {
                $query->where('status', BatchStatus::Expired)->orWhere(function (Builder $query): void {
                    $query
                        ->where('status', BatchStatus::Active)
                        ->where('expires_at', '<', today()->toDateString());
                });
            });
        }

        if ($status === BatchStatus::Active) {
            return $query
                ->where('status', BatchStatus::Active)
                ->where(function (Builder $query): void {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>=', today()->toDateString());
                });
        }

        return $query->where('status', $status);
    }
}
