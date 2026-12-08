<?php

namespace App\Models;

use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Enums\MessageCode;
use App\Enums\WalletActorType;
use Database\Factories\LedgerTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

#[
    Fillable([
        'wallet_id',
        'transaction_no',
        'type',
        'status',
        'amount',
        'idempotency_key',
        'reversal_of',
        'related_transaction_id',
        'note',
        'actor_type',
        'actor_id',
        'resolved_by',
        'resolved_at',
        'ip_address',
        'user_agent',
        'posted_at',
    ]),
]
class LedgerTransaction extends Model
{
    /** @use HasFactory<LedgerTransactionFactory> */
    use HasFactory;

    protected $table = 'ledger_transactions';

    protected static function booted(): void
    {
        static::deleting(static function (): never {
            throw new LogicException('LedgerTransaction records cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'type' => LedgerTransactionType::class,
            'amount' => 'decimal:2',
            'status' => LedgerTransactionStatus::class,
            'actor_type' => WalletActorType::class,
            'posted_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'resolved_by');
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of');
    }

    public function reversals(): HasMany
    {
        return $this->hasMany(self::class, 'reversal_of');
    }

    public function relatedTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'related_transaction_id');
    }

    public function relatedAdjustments(): HasMany
    {
        return $this->hasMany(self::class, 'related_transaction_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function billPayment(): HasOne
    {
        return $this->hasOne(BillPayment::class);
    }

    public function packageOrder(): HasOne
    {
        return $this->hasOne(PackageOrder::class);
    }

    public function topUpCard(): HasOne
    {
        return $this->hasOne(TopUpCard::class, 'ledger_transaction_id')->withTrashed();
    }

    /**
     * Stable copy code for the mobile history card. Title and description
     * share one code; the app appends `_body` for the second line.
     */
    public function historyMessageCode(): ?MessageCode
    {
        return match ($this->type) {
            LedgerTransactionType::Topup => match ($this->status) {
                LedgerTransactionStatus::Completed => MessageCode::TopupSuccess,
                default => null,
            },
            LedgerTransactionType::WifiPackage => match ($this->status) {
                LedgerTransactionStatus::Completed => MessageCode::PkgPurchased,
                LedgerTransactionStatus::Processing => MessageCode::PkgProcessing,
                LedgerTransactionStatus::Review => MessageCode::PkgManualReview,
                LedgerTransactionStatus::Failed => MessageCode::PkgActivationRefunded,
                default => null,
            },
            LedgerTransactionType::FtthBill, LedgerTransactionType::CgBill => match ($this->status) {
                LedgerTransactionStatus::Completed => MessageCode::FtthPaid,
                LedgerTransactionStatus::Processing => MessageCode::FtthProcessing,
                LedgerTransactionStatus::Review => MessageCode::FtthManualReview,
                LedgerTransactionStatus::Failed => MessageCode::FtthRefunded,
                default => null,
            },
            LedgerTransactionType::Refund => MessageCode::WltRefunded,
            LedgerTransactionType::Adjustment => MessageCode::WltAdjusted,
        };
    }

    /** Liability line for the primary wallet, if present. */
    public function walletLiabilityEntry(): ?LedgerEntry
    {
        return $this->entries->first(
            fn(LedgerEntry $entry) => $entry->wallet_id === $this->wallet_id &&
                $entry->ledgerAccount?->isCustomerLiability(),
        );
    }
}
