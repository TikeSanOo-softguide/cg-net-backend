<?php

namespace App\Models;

use App\Enums\TopUpCardStatus;
use Database\Factories\TopUpCardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

#[
    Fillable([
        'serial_no',
        'pin',
        'amount',
        'generate_date',
        'activated_at',
        'expires_at',
        'redeemed_at',
        'redeemed_by',
        'recipient_user_id',
        'status',
        'office_id',
        'batch_id',
        'ledger_transaction_id',
    ]),
]
#[Hidden(['pin', 'pin_encrypted'])]
class TopUpCard extends Model
{
    /** @use HasFactory<TopUpCardFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'top_up_card';

    protected static function booted(): void
    {
        static::deleting(static function (): never {
            throw new LogicException('TopUpCard records cannot be deleted.');
        });
        static::forceDeleting(static function (): never {
            throw new LogicException('TopUpCard records cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expires_at' => 'date',
            'generate_date' => 'date',
            'activated_at' => 'date',
            'redeemed_at' => 'datetime',
            'status' => TopUpCardStatus::class,
        ];
    }

    public function effectiveStatus(): TopUpCardStatus
    {
        if (
            in_array($this->status, [TopUpCardStatus::Active, TopUpCardStatus::Pending], true) &&
            $this->expires_at?->lt(today())
        ) {
            return TopUpCardStatus::Expired;
        }

        return $this->status;
    }

    /**
     * @param  Builder<TopUpCard>  $query
     * @return Builder<TopUpCard>
     */
    public function scopeWhereEffectiveStatus(Builder $query, TopUpCardStatus $status): Builder
    {
        if ($status === TopUpCardStatus::Expired) {
            return $query->where(function (Builder $query): void {
                $query
                    ->where('status', TopUpCardStatus::Expired)
                    ->orWhere(function (Builder $query): void {
                        $query
                            ->whereIn('status', [TopUpCardStatus::Active, TopUpCardStatus::Pending])
                            ->whereDate('expires_at', '<', today());
                    });
            });
        }

        if (in_array($status, [TopUpCardStatus::Active, TopUpCardStatus::Pending], true)) {
            return $query
                ->where('status', $status)
                ->where(function (Builder $query): void {
                    $query->whereNull('expires_at')->orWhereDate('expires_at', '>=', today());
                });
        }

        return $query->where('status', $status);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class)->withTrashed();
    }

    public function redeemedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'redeemed_by');
    }

    public function recipientUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    public function ledgerTransaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'ledger_transaction_id');
    }
}
