<?php

namespace App\Http\Controllers\Api\Transaction;

use App\Enums\MessageCode;
use App\Http\Controllers\Controller;
use App\Http\Resources\TransactionHistoryDetailResource;
use App\Http\Resources\TransactionHistoryResource;
use App\Models\LedgerTransaction;
use App\Support\ApiMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TransactionHistoryController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $transactions = LedgerTransaction::query()
            ->whereHas('wallet', fn (Builder $query) => $query->where('user_id', $request->user()->id))
            ->with([
                'entries' => fn (HasMany $query) => $query->whereNotNull('wallet_id'),
                'packageOrder',
            ])
            ->latest('created_at')
            ->latest('id')
            ->cursorPaginate($validated['per_page'] ?? 20, ['*'], 'cursor');

        return TransactionHistoryResource::collection($transactions);
    }

    public function summary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        $walletId = $request->user()?->wallet?->id;
        $from = Carbon::parse($validated['from'], config('app.timezone'))->startOfDay();
        $to = Carbon::parse($validated['to'], config('app.timezone'))->endOfDay();

        $totals = $walletId === null
            ? (object) ['credit_total' => 0, 'debit_total' => 0]
            : DB::table('ledger_entries')
                ->join(
                    'ledger_transactions',
                    'ledger_transactions.id',
                    '=',
                    'ledger_entries.ledger_transaction_id',
                )
                ->where('ledger_entries.wallet_id', $walletId)
                ->whereBetween('ledger_transactions.created_at', [$from, $to])
                ->selectRaw('COALESCE(SUM(ledger_entries.credit), 0) as credit_total')
                ->selectRaw('COALESCE(SUM(ledger_entries.debit), 0) as debit_total')
                ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'in' => round((float) ($totals->credit_total ?? 0), 1),
                'out' => round((float) ($totals->debit_total ?? 0), 1),
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
        ]);
    }

    public function show(Request $request, int $transaction): TransactionHistoryDetailResource|JsonResponse
    {
        $record = LedgerTransaction::query()
            ->whereKey($transaction)
            ->whereHas('wallet', fn (Builder $query) => $query->where('user_id', $request->user()->id))
            ->with([
                'entries' => fn (HasMany $query) => $query->whereNotNull('wallet_id'),
                'billPayment',
                'packageOrder',
                'topUpCard',
            ])
            ->first();

        if ($record === null) {
            return response()->json(
                ApiMessage::attach(MessageCode::SysNotFound, ['success' => false]),
                404,
            );
        }

        return new TransactionHistoryDetailResource($record);
    }
}
