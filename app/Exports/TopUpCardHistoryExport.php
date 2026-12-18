<?php

namespace App\Exports;

use App\Models\TopUpCard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;

class TopUpCardHistoryExport
{
    /**
     * @param  Builder<TopUpCard>  $query
     */
    public function __construct(
        private readonly Builder $query,
        private readonly bool $includePin,
    ) {}

    /**
     * @return Builder<TopUpCard>
     */
    public function query(): Builder
    {
        return $this->query;
    }

    public function headings(): array
    {
        return [
            'Serial No.',
            ...($this->includePin ? ['PIN'] : []),
            'Point Value',
            'Status',
            'Batch No.',
            'Office',
            'Activated At',
            'Expires At',
            'Redeemed By',
            'Redeemed At',
            'Transaction No.',
        ];
    }

    public function map(mixed $card): array
    {
        /** @var TopUpCard $card */
        $values = [
            $card->serial_no,
            ...(
                $this->includePin
                    ? [$card->pin_encrypted === null ? '' : Crypt::decryptString($card->pin_encrypted)]
                    : []
            ),
            $card->amount,
            $card->effectiveStatus()->value,
            $card->batch?->batch_no ?? '',
            $card->office?->localizedName() ?? '',
            $card->activated_at?->toDateString() ?? '',
            $card->expires_at?->toDateString() ?? '',
            $card->redeemedBy?->name ?? '',
            $card->redeemed_at?->toDateTimeString() ?? '',
            $card->ledgerTransaction?->transaction_no ?? '',
        ];

        return array_map(
            static fn (mixed $value): mixed => is_string($value)
                && ! is_numeric($value)
                && preg_match('/^[\t\r\n ]*[=+\-@]/', $value) === 1
                    ? "'".$value
                    : $value,
            $values,
        );
    }
}
