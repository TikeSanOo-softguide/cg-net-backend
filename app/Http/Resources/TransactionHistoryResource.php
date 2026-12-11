<?php

namespace App\Http\Resources;

use App\Enums\LedgerTransactionType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionHistoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $walletEntry = $this->entries->firstWhere('wallet_id', $this->wallet_id);
        $messageCode = $this->historyMessageCode()?->value;

        return [
            'id' => $this->id,
            'transaction_no' => $this->transaction_no,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'amount' => $this->amount,
            'note' => $this->note,
            'title_code' => $messageCode,
            'description_code' => $messageCode,
            'direction' => $walletEntry
                ? ($walletEntry->credit > 0 ? 'credit' : 'debit')
                : null,
            'balance_before' => $walletEntry?->balance_before,
            'balance_after' => $walletEntry?->balance_after,
            'package' => $this->wifiPackagePayload(),
            'posted_at' => $this->posted_at,
            'created_at' => $this->created_at,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function wifiPackagePayload(): ?array
    {
        if ($this->type !== LedgerTransactionType::WifiPackage) {
            return null;
        }

        $order = $this->packageOrder;
        $snapshot = is_array($order?->snapshot) ? $order->snapshot : [];
        if ($order === null && $snapshot === []) {
            return null;
        }

        return [
            'product_id' => $order?->product_id ?? ($snapshot['product_id'] ?? null),
            'product_name' => $snapshot['product_name'] ?? null,
            'product_speed' => $snapshot['product_speed'] ?? null,
            'month_cycle' => $snapshot['month_cycle'] ?? ($snapshot['term_cycle'] ?? ($snapshot['term_months'] ?? null)),
            'month_cycle_unit' => $snapshot['month_cycle_unit'] ?? ($snapshot['term_cycle_unit'] ?? null),
        ];
    }
}
