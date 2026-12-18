<?php

namespace App\Support;

use App\Enums\TopUpCardStatus;
use App\Models\TopUpCard;
use Illuminate\Database\Eloquent\Builder;

class TopUpCardHistoryQuery
{
    /**
     * @param  array{search: string, status: string, amount: string, office: string, batch: string, from: string, to: string, sort: string, direction: string, remaining?: bool, return_to?: string}  $filters
     * @return Builder<TopUpCard>
     */
    public function build(array $filters): Builder
    {
        return TopUpCard::query()
            ->with([
                'redeemedBy:id,name,phone',
                'batch:id,batch_no,status',
                'office:id,name_en,name_mm,name_zh,cd',
                'ledgerTransaction:id,transaction_no',
            ])
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $query->whereLike('serial_no', "%{$filters['search']}%");
            })
            ->when($filters['status'] !== '', function (Builder $query) use ($filters): void {
                $query->whereEffectiveStatus(TopUpCardStatus::from($filters['status']));
            })
            ->when($filters['amount'] !== '' && is_numeric($filters['amount']), function (Builder $query) use ($filters): void {
                $query->where('amount', $filters['amount']);
            })
            ->when(ctype_digit($filters['office']), function (Builder $query) use ($filters): void {
                $query->where('office_id', (int) $filters['office']);
            })
            ->when($filters['batch'] !== '', function (Builder $query) use ($filters): void {
                if (ctype_digit($filters['batch'])) {
                    $query->where('batch_id', (int) $filters['batch']);
                } else {
                    $query->whereHas('batch', function (Builder $query) use ($filters): void {
                        $query->where('batch_no', $filters['batch']);
                    });
                }
            })
            ->when($filters['from'] !== '', function (Builder $query) use ($filters): void {
                $query->whereDate('created_at', '>=', $filters['from']);
            })
            ->when($filters['to'] !== '', function (Builder $query) use ($filters): void {
                $query->whereDate('created_at', '<=', $filters['to']);
            })
            ->when($filters['remaining'] ?? false, function (Builder $query): void {
                $query
                    ->where('status', TopUpCardStatus::Active)
                    ->whereDate('expires_at', '>=', today());
            })
            ->orderBy($filters['sort'], $filters['direction']);
    }
}
