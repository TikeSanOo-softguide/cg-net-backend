<?php

namespace App\Services\Reports;

use App\Enums\LedgerAccountCode;
use App\Enums\LedgerAccountType;
use App\Enums\LedgerTransactionType;
use App\Enums\TopUpCardStatus;
use App\Models\TopUpCard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class FinancialSummaryService
{
    private ?Carbon $windowStart = null;

    private ?Carbon $windowEnd = null;

    /**
     * @return array{
     *     as_of: string,
     *     top_up_cards: array{
     *         activated: array{count: int, amount: string},
     *         active: array{count: int, amount: string},
     *         pending: array{count: int, amount: string},
     *         redeemed: array{count: int, amount: string},
     *         blocked: array{count: int, amount: string},
     *         expired: array{count: int, amount: string}
     *     },
     *     system_money: array{
     *         accounts: list<array{code: string, name: string, balance: string}>,
     *         wallet_balance: string,
     *         internet_service_revenue: array{ftth: string, cg: string},
     *         adjustments: array{debits: string, credits: string}
     *     },
     *     adjustments: array{debits: string, credits: string, net_expense: string}
     * }
     * @param Carbon|null $windowStart Application-timezone window start.
     * @param Carbon|null $windowEnd Application-timezone window end.
     */
    public function generate(?Carbon $windowStart = null, ?Carbon $windowEnd = null): array
    {
        $this->windowStart = $windowStart;
        $this->windowEnd = $windowEnd;

        return DB::transaction(function (): array {
            $asOf = now();

            $cardTotals = $this->topUpCardTotals();

            // Wallet balances are point-in-time values; only ledger activity is range-filtered.
            $walletBalance = DB::table('wallets')->sum('balance');

            $systemMoneyAccountCodes = [
                LedgerAccountCode::CashTopup,
                LedgerAccountCode::PackageRevenue,
            ];
            $systemAccountCodes = [
                ...$systemMoneyAccountCodes,
                LedgerAccountCode::InternetServiceRevenue,
                LedgerAccountCode::AdjustmentExpense,
            ];
            $systemAccountTotalsQuery = DB::table('ledger_accounts')
                ->leftJoin('ledger_entries', 'ledger_entries.ledger_account_id', '=', 'ledger_accounts.id')
                ->leftJoin(
                    'ledger_transactions',
                    'ledger_transactions.id',
                    '=',
                    'ledger_entries.ledger_transaction_id',
                )
                ->leftJoin(
                    'ledger_transactions as original_transactions',
                    'original_transactions.id',
                    '=',
                    'ledger_transactions.reversal_of',
                )
                ->whereIn('ledger_accounts.code', array_map(
                    fn (LedgerAccountCode $code): string => $code->value,
                    $systemAccountCodes,
                ))
                ->select('ledger_accounts.code', 'ledger_accounts.name')
                ->selectRaw('COALESCE(SUM(ledger_entries.debit), 0) as debits')
                ->selectRaw('COALESCE(SUM(ledger_entries.credit), 0) as credits')
                ->selectRaw(
                    'COALESCE(SUM(CASE WHEN ledger_accounts.code = ? AND COALESCE(original_transactions.type, ledger_transactions.type) = ? THEN ledger_entries.credit - ledger_entries.debit ELSE 0 END), 0) as ftth_service_revenue',
                    [LedgerAccountCode::InternetServiceRevenue->value, LedgerTransactionType::FtthBill->value],
                )
                ->selectRaw(
                    'COALESCE(SUM(CASE WHEN ledger_accounts.code = ? AND COALESCE(original_transactions.type, ledger_transactions.type) = ? THEN ledger_entries.credit - ledger_entries.debit ELSE 0 END), 0) as cg_service_revenue',
                    [LedgerAccountCode::InternetServiceRevenue->value, LedgerTransactionType::CgBill->value],
                );
            $this->applyWindow($systemAccountTotalsQuery, 'ledger_transactions.created_at');
            $systemAccountTotals = $systemAccountTotalsQuery
                ->groupBy('ledger_accounts.id', 'ledger_accounts.code', 'ledger_accounts.name')
                ->get();
            $systemAccountTotalsByCode = $systemAccountTotals->keyBy('code');
            $internetServiceRevenueTotals = $systemAccountTotalsByCode->get(
                LedgerAccountCode::InternetServiceRevenue->value,
            );
            $adjustmentTotals = $systemAccountTotalsByCode->get(LedgerAccountCode::AdjustmentExpense->value);
            $adjustments = [
                'debits' => $this->money($adjustmentTotals->debits ?? 0),
                'credits' => $this->money($adjustmentTotals->credits ?? 0),
                'net_expense' => $this->money(
                    ($adjustmentTotals->debits ?? 0) - ($adjustmentTotals->credits ?? 0),
                ),
            ];

            return [
                'as_of' => $asOf->toISOString(),
                'top_up_cards' => [
                    'activated' => [
                        'count' => $cardTotals['activated']['count'],
                        'amount' => $cardTotals['activated']['amount'],
                    ],
                    'active' => [
                        'count' => $cardTotals['active']['count'],
                        'amount' => $cardTotals['active']['amount'],
                    ],
                    'pending' => [
                        'count' => $cardTotals['pending']['count'],
                        'amount' => $cardTotals['pending']['amount'],
                    ],
                    'redeemed' => [
                        'count' => $cardTotals['redeemed']['count'],
                        'amount' => $cardTotals['redeemed']['amount'],
                    ],
                    'blocked' => [
                        'count' => $cardTotals['blocked']['count'],
                        'amount' => $cardTotals['blocked']['amount'],
                    ],
                    'expired' => [
                        'count' => $cardTotals['expired']['count'],
                        'amount' => $cardTotals['expired']['amount'],
                    ],
                ],
                'system_money' => [
                    'wallet_balance' => $this->money($walletBalance),
                    'accounts' => collect($systemMoneyAccountCodes)
                        ->map(
                            function (LedgerAccountCode $code) use ($systemAccountTotalsByCode): array {
                                $account = $systemAccountTotalsByCode->get($code->value);
                                $debits = $account->debits ?? 0;
                                $credits = $account->credits ?? 0;
                                $balance = match ($code->accountType()) {
                                    LedgerAccountType::Asset, LedgerAccountType::Expense => $debits - $credits,
                                    LedgerAccountType::Liability,
                                    LedgerAccountType::Equity,
                                    LedgerAccountType::Revenue => $credits - $debits,
                                };

                                return [
                                    'code' => $code->value,
                                    'name' => (string) ($account->name ?? $code->label()),
                                    'balance' => $this->money($balance),
                                ];
                            },
                        )
                        ->values()
                        ->all(),
                    'internet_service_revenue' => [
                        'ftth' => $this->money($internetServiceRevenueTotals->ftth_service_revenue ?? 0),
                        'cg' => $this->money($internetServiceRevenueTotals->cg_service_revenue ?? 0),
                    ],
                    'adjustments' => [
                        'debits' => $adjustments['debits'],
                        'credits' => $adjustments['credits'],
                    ],
                ],
                'adjustments' => $adjustments,
            ];
        });
    }

    /**
     * @return array<string, array{count: int, amount: string}>
     */
    private function topUpCardTotals(): array
    {
        $activated = $this->topUpCardTotal(
            static fn (Builder $query) => $query->whereNotNull('activated_at'),
            'activated_at',
            dateOnly: true,
        );
        $active = $this->topUpCardTotal(
            static fn (Builder $query) => $query
                ->where('status', TopUpCardStatus::Active->value)
                ->whereNotNull('activated_at'),
            'activated_at',
            dateOnly: true,
        );
        $pending = $this->topUpCardTotal(
            static fn (Builder $query) => $query->where('status', TopUpCardStatus::Pending->value),
            'created_at',
        );
        $redeemed = $this->topUpCardTotal(
            function (Builder $query): void {
                $query->where('status', TopUpCardStatus::Used->value);
                if (! $this->hasWindow()) {
                    return;
                }

                $query->where(function (Builder $query): void {
                    $query->where(function (Builder $query): void {
                        $query->whereNotNull('redeemed_at');
                        $this->applyWindow($query, 'redeemed_at');
                    })->orWhere(function (Builder $query): void {
                        $query->whereNull('redeemed_at');
                        $this->applyWindow($query, 'created_at');
                    });
                });
            },
        );
        $blocked = $this->topUpCardTotal(
            static fn (Builder $query) => $query->where('status', TopUpCardStatus::Blocked->value),
            'updated_at',
        );
        $expired = $this->topUpCardTotal(
            static fn (Builder $query) => $query->where('status', TopUpCardStatus::Expired->value),
            'updated_at',
        );

        return compact('activated', 'active', 'pending', 'redeemed', 'blocked', 'expired');
    }

    /**
     * @param  callable(Builder<TopUpCard>): mixed  $constraints
     * @return array{count: int, amount: string}
     */
    private function topUpCardTotal(
        callable $constraints,
        ?string $dateColumn = null,
        bool $dateOnly = false,
    ): array {
        $query = TopUpCard::query();
        $constraints($query);
        if ($dateColumn !== null) {
            $this->applyWindow($query, $dateColumn, $dateOnly);
        }

        $total = $query
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(amount), 0) as amount')
            ->first();

        return [
            'count' => (int) $total->count,
            'amount' => $this->money($total->amount),
        ];
    }

    private function applyWindow(
        Builder|\Illuminate\Database\Query\Builder $query,
        string $column,
        bool $dateOnly = false,
    ): void {
        if ($this->windowStart === null || $this->windowEnd === null) {
            return;
        }

        if ($dateOnly) {
            $start = $this->windowStart->toDateString();
            $end = $this->windowEnd->toDateString();
            $query->whereDate($column, '>=', $start)->whereDate($column, '<=', $end);

            return;
        }

        $query->where($column, '>', $this->windowStart)->where($column, '<=', $this->windowEnd);
    }

    private function hasWindow(): bool
    {
        return $this->windowStart !== null && $this->windowEnd !== null;
    }

    private function money(mixed $value): string
    {
        return number_format((float) ($value ?? 0), 2, '.', '');
    }
}
