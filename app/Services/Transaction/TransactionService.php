<?php

namespace App\Services\Transaction;

use BackedEnum;
use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Enums\WalletActorType;
use App\Models\Admin;
use App\Models\LedgerTransaction;
use App\Models\Wallet;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class TransactionService
{
    /** @return array{customer_id: int|null, search: string, open_transaction: string, actor_type: string, type: string, status: string, direction: string, from: string, to: string} */
    public function filters(Request $request): array
    {
        $from = $request->query('from');
        $to = $request->query('to');

        return [
            'customer_id' => $request->integer('customer_id') ?: null,
            'search' => trim($request->string('search')->toString()),
            'open_transaction' => trim($request->string('open_transaction')->toString()),
            'actor_type' => $request->string('actor_type')->toString(),
            'type' => $request->string('type')->toString(),
            'status' => $request->string('status')->toString(),
            'direction' => $request->string('direction')->toString(),
            'from' => $from === '' ? '' : $request->date('from')?->toDateString() ?? '',
            'to' => $to === '' ? '' : $request->date('to')?->toDateString() ?? '',
        ];
    }

    public function query(array $filters): Builder
    {
        $query = LedgerTransaction::query()->with([
            'wallet.user:id,name,phone',
            'resolvedBy:id,username',
            'entries.ledgerAccount',
            'packageOrder:id,ledger_transaction_id,status,order_no',
            'topUpCard',
            'billPayment',
            'reversalOf:id,transaction_no,note',
            'reversalOf.billPayment',
            'reversalOf.packageOrder',
            'relatedTransaction:id,transaction_no',
        ]);

        return $this->applyFilters($query, $filters)->latest('created_at')->latest('id');
    }

    private function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when(
                $filters['customer_id'],
                fn($query) => $query->whereIn(
                    'wallet_id',
                    Wallet::query()->select('id')->where('user_id', $filters['customer_id']),
                ),
            )
            ->when(
                $filters['open_transaction'] !== '',
                fn($query) => $query->where('transaction_no', $filters['open_transaction']),
            )
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $query->where(function ($query) use ($filters): void {
                    $query
                        ->whereLike('transaction_no', '%' . $filters['search'] . '%')
                        ->orWhereLike('idempotency_key', '%' . $filters['search'] . '%')
                        ->orWhereLike('note', '%' . $filters['search'] . '%')
                        ->orWhereLike('ip_address', '%' . $filters['search'] . '%')
                        ->orWhereLike('user_agent', '%' . $filters['search'] . '%')
                        ->orWhereHas('billPayment', function ($billPayment) use ($filters): void {
                            $billPayment->whereLike('order_no', '%' . $filters['search'] . '%');
                        })
                        ->orWhereHas('packageOrder', function ($packageOrder) use ($filters): void {
                            $packageOrder->whereLike('order_no', '%' . $filters['search'] . '%');
                        })
                        ->orWhereHas('reversalOf', function ($reversalOf) use ($filters): void {
                            $reversalOf->whereLike('transaction_no', '%' . $filters['search'] . '%');
                        })
                        ->orWhereHas('relatedTransaction', function ($relatedTransaction) use ($filters): void {
                            $relatedTransaction->whereLike('transaction_no', '%' . $filters['search'] . '%');
                        })
                        ->orWhereHas('wallet.user', function ($user) use ($filters): void {
                            $user
                                ->whereLike('name', '%' . $filters['search'] . '%')
                                ->orWhereLike('phone', '%' . $filters['search'] . '%');
                        });
                });
            })
            ->when(
                in_array($filters['actor_type'], array_column(WalletActorType::cases(), 'value'), true),
                fn($query) => $query->where('actor_type', $filters['actor_type']),
            )
            ->when(
                in_array($filters['type'], array_column(LedgerTransactionType::cases(), 'value'), true),
                fn($query) => $query->where('type', $filters['type']),
            )
            ->when(
                in_array($filters['status'], array_column(LedgerTransactionStatus::cases(), 'value'), true),
                fn($query) => $query->where('status', $filters['status']),
            )
            ->when(
                $filters['from'],
                fn($query) => $query->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay()),
            )
            ->when(
                $filters['to'],
                fn($query) => $query->where('created_at', '<', Carbon::parse($filters['to'])->addDay()->startOfDay()),
            )
            ->when(in_array($filters['direction'], ['credit', 'debit'], true), function ($query) use ($filters): void {
                $column = $filters['direction'];

                $query->whereExists(
                    fn($entry) => $entry
                        ->selectRaw('1')
                        ->from('ledger_entries')
                        ->whereColumn('ledger_entries.ledger_transaction_id', 'ledger_transactions.id')
                        ->whereNotNull('ledger_entries.wallet_id')
                        ->where("ledger_entries.{$column}", '>', 0),
                );
            });
    }

    public function paginate(array $filters, string $pageName = 'page'): LengthAwarePaginator
    {
        $paginator = $this->query($filters)
            ->paginate(15, ['*'], $pageName)
            ->withQueryString();

        $adminIds = $paginator
            ->getCollection()
            ->where('actor_type', WalletActorType::Admin)
            ->pluck('actor_id')
            ->filter()
            ->unique()
            ->values();

        $adminNames = $adminIds->isEmpty() ? collect() : Admin::query()->whereKey($adminIds)->pluck('username', 'id');

        return $paginator->through(
            fn(LedgerTransaction $transaction) => $this->payload(
                $transaction,
                $adminNames->get($transaction->actor_id),
                $transaction->resolvedBy?->username,
            ),
        );
    }

    /** @return list<array{type: string, amount: string}> */
    public function totalsByType(array $filters): array
    {
        return $this->applyFilters(LedgerTransaction::query(), $filters)
            ->select('type')
            ->selectRaw('SUM(amount) as total_amount')
            ->groupBy('type')
            ->orderBy('type')
            ->get()
            ->map(function ($row): array {
                $type = $row->type;

                return [
                    'type' => $type instanceof BackedEnum ? (string) $type->value : (string) $type,
                    'amount' => (string) ($row->total_amount ?? '0'),
                ];
            })
            ->values()
            ->all();
    }

    private function resolvedById(LedgerTransaction $transaction): ?int
    {
        return $transaction->resolved_by !== null ? (int) $transaction->resolved_by : null;
    }

    private function resolvedAt(LedgerTransaction $transaction): ?string
    {
        return $transaction->resolved_at?->toISOString();
    }

    public function payload(
        LedgerTransaction $transaction,
        ?string $adminName = null,
        ?string $resolvedByName = null,
    ): array {
        $liabilityEntry = $transaction->walletLiabilityEntry();
        $direction = $liabilityEntry ? ($liabilityEntry->isCredit() ? 'credit' : 'debit') : null;

        $orderNo = $transaction->billPayment?->order_no ?? $transaction->packageOrder?->order_no;
        $resolvedBy = $this->resolvedById($transaction);
        $resolvedAt = $this->resolvedAt($transaction);

        return [
            'id' => $transaction->id,
            'transaction_no' => $transaction->transaction_no,
            'order_no' => $orderNo,
            'type' => $transaction->type->value,
            'status' => $transaction->status->value,
            'direction' => $direction,
            'amount' => $transaction->amount,
            'created_at' => $transaction->created_at?->toISOString(),
            'wallet_id' => $transaction->wallet_id,
            'customer' => $transaction->wallet?->user
                ? [
                    'id' => $transaction->wallet->user->id,
                    'name' => $transaction->wallet->user->name,
                    'phone' => $transaction->wallet->user->phone,
                ]
                : null,
            'actor_type' => $transaction->actor_type?->value,
            'actor_id' => $transaction->actor_type === WalletActorType::System ? null : $transaction->actor_id,
            'actor_name' => $transaction->actor_type === WalletActorType::Admin ? $adminName : null,
            'ip_address' => $transaction->ip_address,
            'user_agent' => $transaction->user_agent,
            'idempotency_key' => $transaction->idempotency_key,
            'reversal_of' => $transaction->reversalOf?->transaction_no,
            'reversal_of_note' => $transaction->reversalOf?->note,
            'related_transaction' => $transaction->relatedTransaction
                ? [
                    'id' => $transaction->relatedTransaction->id,
                    'transaction_no' => $transaction->relatedTransaction->transaction_no,
                ]
                : null,
            'note' => $transaction->note,
            'resolved_by' => $resolvedBy,
            'resolved_by_name' => $resolvedByName,
            'resolved_at' => $resolvedAt,
            'wallet_entry' => $liabilityEntry
                ? [
                    'type' => $direction,
                    'balance_before' => $liabilityEntry->balance_before,
                    'balance_after' => $liabilityEntry->balance_after,
                ]
                : null,
            'related' => [
                'bill_payment_id' => $transaction->billPayment?->id,
                'bill_payment_account' => $transaction->billPayment
                    ? [
                        'status' => $transaction->billPayment->status->value,
                    ]
                    : null,
                'package_order_id' => $transaction->packageOrder?->id,
                'package_order_detail' => $transaction->packageOrder
                    ? [
                        'status' => $transaction->packageOrder->status->value,
                    ]
                    : null,
                'top_up_card_serial_no' => $transaction->topUpCard?->serial_no,
            ],
        ];
    }
}
