<?php

namespace App\Http\Controllers\Reports;

use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Http\Controllers\Controller;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EodReportController extends Controller
{
    public function index(Request $request): Response
    {
        $date = $request->date('date')?->toDateString() ?? now()->toDateString();
        $transactionTypes = array_column(LedgerTransactionType::cases(), 'value');
        $type = $request->string('type')->toString();
        $direction = $request->string('direction')->toString();
        $filters = [
            'search' => trim($request->string('search')->toString()),
            'type' => in_array($type, $transactionTypes, true) ? $type : '',
            'direction' => in_array($direction, ['credit', 'debit'], true) ? $direction : '',
        ];

        // Only customer-liability lines (wallet_id set) count toward wallet money movement for EOD.
        $entriesForDate = LedgerEntry::query()
            ->whereNotNull('wallet_id')
            ->whereDate('created_at', $date);

        $credits = (clone $entriesForDate)->sum('credit');
        $debits = (clone $entriesForDate)->sum('debit');

        $transactionStatuses = LedgerTransaction::query()
            ->whereDate('created_at', $date)
            ->select('status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total): int => (int) $total);

        $breakdownByType = LedgerEntry::query()
            ->join('ledger_transactions', 'ledger_transactions.id', '=', 'ledger_entries.ledger_transaction_id')
            ->whereNotNull('ledger_entries.wallet_id')
            ->whereDate('ledger_entries.created_at', $date)
            ->select('ledger_transactions.type as transaction_type')
            ->selectRaw('COUNT(*) as entries')
            ->selectRaw('SUM(ledger_entries.credit) as credits')
            ->selectRaw('SUM(ledger_entries.debit) as debits')
            ->groupBy('ledger_transactions.type')
            ->get()
            ->keyBy('transaction_type');

        $breakdown = collect([
            LedgerTransactionType::FtthBill,
            LedgerTransactionType::CgBill,
            LedgerTransactionType::WifiPackage,
            LedgerTransactionType::Refund,
            LedgerTransactionType::Adjustment,
        ])->map(function (LedgerTransactionType $type) use ($breakdownByType): array {
            $row = $breakdownByType->get($type->value);

            return [
                'type' => $type->value,
                'entries' => (int) ($row->entries ?? 0),
                'credits' => (int) ($row->credits ?? 0),
                'debits' => (int) ($row->debits ?? 0),
            ];
        });

        $entries = LedgerEntry::query()
            ->with([
                'wallet.user:id,name',
                'ledgerTransaction:id,transaction_no,type',
                'ledgerTransaction.entries.ledgerAccount:id,code,name,type',
                'ledgerTransaction.entries.wallet.user:id,name',
            ])
            ->whereNotNull('wallet_id')
            ->whereDate('created_at', $date)
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->whereHas(
                            'ledgerTransaction',
                            fn (Builder $transactionQuery) => $transactionQuery->whereLike(
                                'transaction_no',
                                $search,
                            ),
                        )
                        ->orWhereHas(
                            'wallet.user',
                            fn (Builder $customerQuery) => $customerQuery
                                ->whereLike('name', $search)
                                ->orWhereLike('phone', $search),
                        );
                });
            })
            ->when(
                $filters['type'] !== '',
                fn (Builder $query) => $query->whereHas(
                    'ledgerTransaction',
                    fn (Builder $transactionQuery) => $transactionQuery->where('type', $filters['type']),
                ),
            )
            ->when(
                $filters['direction'] !== '',
                fn (Builder $query) => $query->where($filters['direction'], '>', 0),
            )
            ->latest('created_at')
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(
                fn (LedgerEntry $entry): array => [
                    'id' => $entry->id,
                    'transaction_no' => $entry->ledgerTransaction?->transaction_no,
                    'customer_id' => $entry->wallet?->user?->id,
                    'customer' => $entry->wallet?->user?->name,
                    'transaction_type' => $entry->ledgerTransaction?->type?->value,
                    'direction' => $entry->isCredit() ? 'credit' : 'debit',
                    'amount' => $entry->amount(),
                    'balance_after' => $entry->balance_after,
                    'created_at' => $entry->created_at,
                    'ledger_entries' => $entry->ledgerTransaction?->entries
                        ->sortBy('line_no')
                        ->map(
                            fn (LedgerEntry $line): array => [
                                'id' => $line->id,
                                'line_no' => $line->line_no,
                                'account_code' => $line->ledgerAccount?->code,
                                'account_name' => $line->ledgerAccount?->name,
                                'customer' => $line->wallet?->user?->name,
                                'debit' => $line->debit,
                                'credit' => $line->credit,
                                'balance_after' => $line->balance_after,
                                'created_at' => $line->created_at,
                            ],
                        )
                        ->values()
                        ->all() ?? [],
                ],
            );

        return Inertia::render('Reports/Eod/Index', [
            'date' => $date,
            'summary' => [
                'entries' => (clone $entriesForDate)->count(),
                'credits' => (int) $credits,
                'debits' => (int) $debits,
                'net' => (int) $credits - (int) $debits,
                'completed_transactions' => $transactionStatuses[LedgerTransactionStatus::Completed->value] ?? 0,
                'processing_transactions' => $transactionStatuses[LedgerTransactionStatus::Processing->value] ?? 0,
                'review_transactions' => $transactionStatuses[LedgerTransactionStatus::Review->value] ?? 0,
                'failed_transactions' => $transactionStatuses[LedgerTransactionStatus::Failed->value] ?? 0,
            ],
            'breakdown' => $breakdown,
            'entries' => $entries,
            'filters' => $filters,
            'filterOptions' => [
                'types' => $transactionTypes,
            ],
        ]);
    }
}
