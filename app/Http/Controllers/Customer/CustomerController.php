<?php

namespace App\Http\Controllers\Customer;

use App\Enums\ActivityLogEvent;

use App\Enums\ActivityLogName;
use App\Enums\CustomerPackageStatus;
use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\AdjustCustomerWalletRequest;
use App\Http\Requests\Customer\BindAccountNumberRequest;
use App\Http\Requests\Customer\CustomerData;
use App\Http\Requests\Customer\StoreCustomerRequest;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Http\Requests\Customer\UpdateCustomerStatusRequest;
use App\Models\BillPayment;
use App\Models\CgNetProduct;
use App\Models\User;
use App\Models\UserLog;
use App\Services\BroarbandAccount\AccountInfoService;
use App\Services\BroarbandAccount\BroadbandApiException;
use App\Services\Customer\WalletAdjustmentService;
use App\Services\Ledger\LedgerPoster;
use App\Services\Transaction\TransactionService;
use App\Support\AppPermissions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $dateFilters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $search = trim((string) $request->string('search'));
        $status = $request->string('status')->toString();
        $serviceType = $request->string('service_type')->toString();
        $serviceType = in_array($serviceType, ['FTTH', 'CG'], true) ? $serviceType : '';
        $sort = $request->string('sort')->toString();
        $direction = $request->string('direction')->toString() === 'asc' ? 'asc' : 'desc';
        $sortable = ['name', 'status', 'wallet', 'created_at'];

        if (!in_array($sort, $sortable, true)) {
            $sort = 'created_at';
        }

        $customers = User::query()
            ->when(
                $sort === 'wallet',
                fn($query) => $query->select('users.*')->leftJoin('wallets', 'wallets.user_id', '=', 'users.id'),
            )
            ->with(['wallet:id,user_id,balance'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query
                        ->whereLike('users.name', '%' . $search . '%')
                        ->orWhereLike('users.phone', '%' . ltrim($search, '+') . '%')
                        ->orWhereLike('users.broadband_account_number', '%' . ltrim($search, '+') . '%');
                });
            })
            ->when($status !== '' && in_array($status, array_column(UserStatus::cases(), 'value'), true), function (
                $query,
            ) use ($status): void {
                $query->where('users.status', $status);
            })
            ->when($serviceType !== '', function ($query) use ($serviceType): void {
                $values = $serviceType === 'CG' ? ['CG', 'CG Router'] : ['FTTH'];
                $query->whereIn('users.service_type', $values);
            })
            ->when(
                ($dateFilters['from'] ?? '') !== '',
                fn($query) => $query->whereDate('users.created_at', '>=', $dateFilters['from']),
            )
            ->when(
                ($dateFilters['to'] ?? '') !== '',
                fn($query) => $query->whereDate('users.created_at', '<=', $dateFilters['to']),
            )
            ->when(
                $sort === 'wallet',
                fn($query) => $query->orderBy('wallets.balance', $direction),
                fn($query) => $query->orderBy('users.' . $sort, $direction),
            )
            ->paginate(15)
            ->withQueryString()
            ->through(function (User $customer) {
                return [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'phone' => $customer->phone,
                    'status' => $customer->status->value,
                    'wallet_balance' => $customer->wallet?->balance ?? '0.00',
                    'service_type' => $customer->service_type,
                    'broadband_account_number' => $customer->broadband_account_number,
                    'created_at' => $customer->created_at?->toDateString(),
                ];
            });

        return Inertia::render('Customer/Index', [
            'customers' => $customers,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'service_type' => $serviceType,
                'from' => $dateFilters['from'] ?? '',
                'to' => $dateFilters['to'] ?? '',
                'sort' => $sort,
                'direction' => $direction,
            ],
        ]);
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('customers.index');
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $payload = CustomerData::payload($request->validated());

        $customer = DB::transaction(function () use ($payload) {
            $customer = User::query()->create($payload);
            $wallet = $customer->wallet()->create(['balance' => 0]);
            app(LedgerPoster::class)->ensureCustomerLiabilityAccount($wallet);

            return $customer;
        });

        activity(ActivityLogName::Customers->value)
            ->causedBy($request->user())
            ->performedOn($customer)
            ->event(ActivityLogEvent::Created->value)
            ->withProperties(Arr::except($payload, ['password']))
            ->log('customer_created');

        if ($request->headers->has('X-Modal')) {
            return redirect()->route('customers.index')->with('success', 'customers.created');
        }

        return redirect()->route('customers.show', $customer)->with('success', 'customers.created');
    }

    public function show(Request $request, User $customer, TransactionService $transactions): Response
    {
        $locale = app()->getLocale();
        $activeToken = $customer
            ->tokens()
            ->where(fn($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest('created_at')
            ->first();
        $latestAuthEvent = UserLog::query()
            ->where('user_id', $customer->id)
            ->whereIn('event', ['login_success', 'register_complete'])
            ->latest('created_at')
            ->first();
        $authMetadata = is_array($latestAuthEvent?->metadata) ? $latestAuthEvent->metadata : [];
        $deviceName = is_string($authMetadata['device_name'] ?? null) ? trim($authMetadata['device_name']) : '';
        $platform = strtolower(is_string($authMetadata['platform'] ?? null) ? trim($authMetadata['platform']) : '');

        $customer->load(['wallet', 'wallet.transactions' => fn($query) => $query->latest()->limit(10)]);

        $topUpSerialSearch = trim($request->string('topup_search')->toString());
        $topUpHistory = $customer
            ->toppedUpCards()
            ->when(
                $topUpSerialSearch !== '',
                fn($query) => $query->whereLike('serial_no', '%' . $topUpSerialSearch . '%'),
            )
            ->latest('redeemed_at')
            ->paginate(10, ['*'], 'topup_page')
            ->withQueryString()
            ->through(
                fn($card) => [
                    'id' => $card->id,
                    'serial_no' => $card->serial_no,
                    'amount' => $card->amount,
                    'status' => $card->status->value,
                    'redeemed_at' => $card->redeemed_at,
                ],
            );

        $rechargeAccountSearch = trim($request->string('recharge_account')->toString());
        $rechargeProductId = trim($request->string('recharge_product')->toString());
        $rechargeServiceType = trim($request->string('recharge_service_type')->toString());
        $rechargeBaseQuery = BillPayment::query()->whereHas(
            'ledgerTransaction.wallet',
            fn($query) => $query->where('user_id', $customer->id),
        );
        $rechargeCatalogProducts = CgNetProduct::query()
            ->whereIn('type', ['FTTH', 'CG', 'CG Router'])
            ->orderBy('product_name')
            ->get([
                'id',
                'type',
                'product_id',
                'sort_order',
                'product_name',
                'product_name_en',
                'product_name_my',
                'product_name_zh',
            ]);
        $rechargePackageOptions = $rechargeCatalogProducts->unique('product_id')->values();
        $rechargeServiceTypes = ['FTTH', 'CG'];
        $rechargeHistory = $rechargeBaseQuery
            ->when(
                $rechargeAccountSearch !== '',
                fn($query) => $query->whereLike('broadband_account_number', '%' . $rechargeAccountSearch . '%'),
            )
            ->when($rechargeProductId !== '', fn($query) => $query->where('product_id', $rechargeProductId))
            ->when($rechargeServiceType !== '', fn($query) => $query->where('service_type', $rechargeServiceType))
            ->with('ledgerTransaction:id,wallet_id,amount')
            ->latest('created_at')
            ->paginate(10, ['*'], 'recharge_page')
            ->withQueryString()
            ->through(function (BillPayment $payment): array {
                $snapshotProductName = is_array($payment->snapshot) ? $payment->snapshot['product_name'] ?? null : null;
                $snapshotProductName = is_string($snapshotProductName) ? trim($snapshotProductName) : null;

                return [
                    'id' => $payment->id,
                    'account_number' => $payment->broadband_account_number,
                    'package_name' => $snapshotProductName !== '' ? $snapshotProductName : null,
                    'service_type' => $payment->service_type,
                    'amount' => (string) ($payment->ledgerTransaction?->amount ?? ($payment->product_price ?? '0.00')),
                    'status' => $payment->status->value,
                    'created_at' => $payment->created_at,
                ];
            });

        $walletId = $customer->wallet?->id;
        $walletTransactionSummaries = collect();

        if ($walletId) {
            $walletEntryTotals = DB::table('ledger_entries')
                ->select('ledger_transaction_id')
                ->selectRaw('SUM(credit) as credit_amount')
                ->selectRaw('SUM(debit) as debit_amount')
                ->selectRaw('MAX(CASE WHEN credit > 0 THEN 1 ELSE 0 END) as has_credit')
                ->selectRaw('MAX(CASE WHEN debit > 0 THEN 1 ELSE 0 END) as has_debit')
                ->where('wallet_id', $walletId)
                ->groupBy('ledger_transaction_id');

            $walletTransactionSummaries = DB::table('ledger_transactions as transactions')
                ->leftJoinSub(
                    $walletEntryTotals,
                    'wallet_entry_totals',
                    'wallet_entry_totals.ledger_transaction_id',
                    '=',
                    'transactions.id',
                )
                ->where('transactions.wallet_id', $walletId)
                ->select('transactions.type')
                ->selectRaw('COUNT(*) as count')
                ->selectRaw('SUM(transactions.amount) as amount')
                ->selectRaw('SUM(COALESCE(wallet_entry_totals.credit_amount, 0)) as credit_amount')
                ->selectRaw('SUM(COALESCE(wallet_entry_totals.debit_amount, 0)) as debit_amount')
                ->selectRaw('SUM(COALESCE(wallet_entry_totals.has_credit, 0)) as credit_count')
                ->selectRaw('SUM(COALESCE(wallet_entry_totals.has_debit, 0)) as debit_count')
                ->groupBy('transactions.type')
                ->get()
                ->keyBy('type');
        }

        $formatAmount = fn($amount) => number_format((float) ($amount ?? 0), 2, '.', '');
        $adjustmentSummary = $walletTransactionSummaries->get(LedgerTransactionType::Adjustment->value);
        $transactionOverview = collect([
            ['key' => 'topup', 'type' => LedgerTransactionType::Topup],
            ['key' => 'ftth_bill', 'type' => LedgerTransactionType::FtthBill],
            ['key' => 'cg_bill', 'type' => LedgerTransactionType::CgBill],
            ['key' => 'wifi_package', 'type' => LedgerTransactionType::WifiPackage],
            ['key' => 'refund', 'type' => LedgerTransactionType::Refund],
        ])
            ->mapWithKeys(function (array $type) use ($walletTransactionSummaries, $formatAmount) {
                $summary = $walletTransactionSummaries->get($type['type']->value);

                return [
                    $type['key'] => [
                        'count' => (int) ($summary->count ?? 0),
                        'amount' => $formatAmount($summary->amount ?? 0),
                    ],
                ];
            })
            ->put('adjustment', [
                'credit' => [
                    'count' => (int) ($adjustmentSummary->credit_count ?? 0),
                    'amount' => $formatAmount($adjustmentSummary->credit_amount ?? 0),
                ],
                'debit' => [
                    'count' => (int) ($adjustmentSummary->debit_count ?? 0),
                    'amount' => $formatAmount($adjustmentSummary->debit_amount ?? 0),
                ],
            ]);

        $transactionFilters = [...$transactions->filters($request), 'customer_id' => $customer->id];
        $transactionStatus = $transactionFilters['status'];
        $transactionDirection = $transactionFilters['direction'];
        $transactionFrom = $transactionFilters['from'];
        $transactionTo = $transactionFilters['to'];

        $transactionPage =
            $request->string('transactions')->toString() === 'all'
                ? $transactions->paginate($transactionFilters, 'transaction_page')
                : null;

        $packageStatus = $request->string('package_status')->toString();
        if (!in_array($packageStatus, ['active', 'expired'], true)) {
            $packageStatus = 'active';
        }
        $packageAccountSearch = trim($request->string('package_account')->toString());
        $packageProductId = trim($request->string('package_product')->toString());
        $packageOptions = CgNetProduct::query()
            ->where('type', 'CG_NET')
            ->orderBy('product_name')
            ->get([
                'id',
                'type',
                'product_id',
                'sort_order',
                'product_name',
                'product_name_en',
                'product_name_my',
                'product_name_zh',
            ])
            ->unique('product_id')
            ->values();
        $canViewPassword = $request->user()->can(AppPermissions::CustomerPackageViewPassword);
        $packageHistory = $customer
            ->customerPackages()
            ->with(['packageOrder:id,snapshot,account,activation_password'])
            ->when(
                $packageStatus === 'expired',
                fn($query) => $query->where(function ($query): void {
                    $query->where('status', CustomerPackageStatus::Expired)->orWhere(function ($query): void {
                        $query
                            ->where('status', CustomerPackageStatus::Active)
                            ->whereNotNull('expires_at')
                            ->where('expires_at', '<=', now());
                    });
                }),
                fn($query) => $query->where('status', CustomerPackageStatus::Active)->where(function ($query): void {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                }),
            )
            ->when(
                $packageAccountSearch !== '',
                fn($query) => $query->whereHas(
                    'packageOrder',
                    fn($orderQuery) => $orderQuery->whereLike('account', '%' . $packageAccountSearch . '%'),
                ),
            )
            ->when(
                $packageProductId !== '',
                fn($query) => $query->whereHas(
                    'packageOrder',
                    fn($orderQuery) => $orderQuery->where('product_id', $packageProductId),
                ),
            )
            ->orderByDesc('starts_at')
            ->paginate(10, ['*'], 'package_page')
            ->withQueryString()
            ->through(function ($row) use ($canViewPassword): array {
                $snapshotProductName = $row->packageOrder?->snapshot['product_name'] ?? null;
                $snapshotProductName =
                    is_string($snapshotProductName) && trim($snapshotProductName) !== ''
                        ? trim($snapshotProductName)
                        : null;
                $status =
                    $row->status === CustomerPackageStatus::Active &&
                    $row->expires_at !== null &&
                    $row->expires_at->lte(now())
                        ? CustomerPackageStatus::Expired
                        : $row->status;

                return [
                    'id' => $row->id,
                    'package_name' => $snapshotProductName,
                    'cg_net_account' => $row->packageOrder?->account,
                    'activation_password' => $canViewPassword ? $row->packageOrder?->activation_password : null,
                    'starts_at' => $row->starts_at,
                    'expires_at' => $row->expires_at,
                    'status' => $status->value,
                ];
            });

        $showAllTransactions = $request->string('transactions')->toString() === 'all';
        $accountBinding = null;

        if (!$showAllTransactions && $customer->service_type !== null && $customer->broadband_account_number !== null) {
            $accountBinding = [
                'account_number' => $customer->broadband_account_number,
                'service_type' => $customer->service_type,
                'package_name' => null,
                'address' => null,
                'starttime' => null,
                'endtime' => null,
            ];
        }

        return Inertia::render('Customer/Show', [
            'customer' => $this->customerPayload($customer),
            'activeSession' => $activeToken !== null,
            'sessionInfo' => $activeToken
                ? [
                    'device_name' => $deviceName !== '' ? $deviceName : ($latestAuthEvent?->user_agent ?: null),
                    'platform' => in_array($platform, ['android', 'ios', 'web'], true) ? $platform : null,
                    'ip_address' => $latestAuthEvent?->ip_address,
                    'last_used_at' => $activeToken->last_used_at,
                    'expires_at' => $activeToken->expires_at,
                ]
                : null,
            'accountBinding' => $accountBinding,
            'packageHistory' => $packageHistory,
            'packageStatus' => $packageStatus,
            'packageHistoryFilters' => [
                'account' => $packageAccountSearch,
                'product' => $packageProductId,
            ],
            'packageHistoryOptions' => $packageOptions,
            'wallet' => [
                'balance' => $customer->wallet?->balance ?? '0.00',
                'transaction_overview' => $transactionOverview,
                'transactions' =>
                    $customer->wallet?->transactions
                        ->map(
                            fn($transaction) => [
                                'id' => $transaction->id,
                                'transaction_no' => $transaction->transaction_no,
                                'type' => $transaction->type->value,
                                'status' => $transaction->status->value,
                                'amount' => $transaction->amount,
                                'created_at' => $transaction->created_at?->toDateString(),
                            ],
                        )
                        ->values() ?? collect(),
            ],
            'transactionPage' => $transactionPage,
            'transactionTypeTotals' => $transactionPage ? $transactions->totalsByType($transactionFilters) : [],
            'transactionFilters' => [
                'customer_id' => $customer->id,
                'search' => $transactionFilters['search'],
                'actor_type' => '',
                'type' => $transactionFilters['type'],
                'status' => $transactionStatus,
                'direction' => $transactionDirection,
                'from' => $transactionFrom ?? '',
                'to' => $transactionTo ?? '',
            ],
            'transactionFilterOptions' => [
                'actor_types' => [],
                'types' => array_column(LedgerTransactionType::cases(), 'value'),
                'statuses' => array_column(LedgerTransactionStatus::cases(), 'value'),
            ],
            'topUpHistory' => $topUpHistory,
            'topUpHistoryFilters' => ['serial_no' => $topUpSerialSearch],
            'rechargeHistory' => $rechargeHistory,
            'rechargeHistoryFilters' => [
                'account' => $rechargeAccountSearch,
                'product' => $rechargeProductId,
                'service_type' => $rechargeServiceType,
            ],
            'rechargeHistoryOptions' => $rechargePackageOptions,
            'rechargeServiceTypes' => $rechargeServiceTypes,
        ]);
    }

    public function accountBinding(User $customer, AccountInfoService $accountInfoService): JsonResponse
    {
        $accountNumber = $customer->broadband_account_number;
        $serviceType = $customer->service_type;

        if ($accountNumber === null || $accountNumber === '' || $serviceType === null || $serviceType === '') {
            return response()->json(['accountBinding' => null]);
        }

        try {
            $account = $accountInfoService->findAccount($serviceType, $accountNumber);
        } catch (ConnectionException | BroadbandApiException $exception) {
            report($exception);

            return response()->json(['message' => 'Unable to load broadband account information.'], 502);
        }

        return response()->json([
            'accountBinding' => [
                'account_number' => $account['account'] ?? $accountNumber,
                'service_type' => $serviceType,
                'package_name' => $account['productName'] ?? null,
                'address' => $account['address'] ?? null,
                'starttime' => $account['starttime'] ?? null,
                'endtime' => $account['endtime'] ?? null,
            ],
        ]);
    }

    public function edit(User $customer): RedirectResponse
    {
        return redirect()->route('customers.show', $customer);
    }

    public function update(UpdateCustomerRequest $request, User $customer): RedirectResponse
    {
        $payload = CustomerData::payload($request->validated());
        $customer->update($payload);

        activity(ActivityLogName::Customers->value)
            ->causedBy($request->user())
            ->performedOn($customer)
            ->event(ActivityLogEvent::Updated->value)
            ->withProperties([
                ...Arr::except($payload, ['password']),
                ...isset($payload['password']) ? ['password_reset' => true] : [],
            ])
            ->log('customer_updated');

        if ($request->headers->has('X-Modal')) {
            return back()->with('success', 'customers.updated');
        }

        return redirect()->route('customers.show', $customer)->with('success', 'customers.updated');
    }

    public function destroy(Request $request, User $customer): RedirectResponse
    {
        abort(403, 'Customer accounts cannot be deleted. Suspend the account instead.');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        abort(403, 'Customer accounts cannot be deleted. Suspend the account instead.');
    }

    public function updateStatus(UpdateCustomerStatusRequest $request, User $customer): RedirectResponse
    {
        $status = UserStatus::from($request->validated('status'));
        $previous = $customer->status;

        if ($previous === $status) {
            return back();
        }

        $customer->update(['status' => $status]);

        activity(ActivityLogName::Customers->value)
            ->causedBy($request->user())
            ->performedOn($customer)
            ->event(ActivityLogEvent::StatusChanged->value)
            ->withProperties([
                'from' => $previous->value,
                'to' => $status->value,
            ])
            ->log('customer_status_updated');

        return back()->with(
            'success',
            $status === UserStatus::Suspended ? 'customers.suspended' : 'customers.reactivated',
        );
    }

    public function revokeSession(Request $request, User $customer): RedirectResponse
    {
        $hasActiveSession = $customer
            ->tokens()
            ->where(fn($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();

        $customer->revokeSessions();

        if ($hasActiveSession) {
            activity(ActivityLogName::Customers->value)
                ->causedBy($request->user())
                ->performedOn($customer)
                ->event(ActivityLogEvent::SessionRevoked->value)
                ->log('customer_session_revoked');
        }

        return back()->with('success', 'customers.session_removed');
    }

    public function bindAccount(
        AccountInfoService $accountInfoService,
        BindAccountNumberRequest $request,
        User $customer,
    ): RedirectResponse {
        $validated = $request->validated();

        $serviceType = $validated['service_type'];
        $accountNumber = $validated['account_number'];
        $storedServiceType = $accountInfoService->storedServiceType($serviceType);

        if ($customer->service_type === $storedServiceType && $customer->broadband_account_number === $accountNumber) {
            return back()->with('success', 'customers.account_already_bound');
        }

        try {
            $account = $accountInfoService->findAccount($serviceType, $accountNumber);
        } catch (ConnectionException | BroadbandApiException $e) {
            report($e);

            return back()->withErrors([
                'account_number' => 'customers.account_not_found',
            ]);
        }

        if (!$account) {
            return back()->withErrors([
                'account_number' => 'customers.account_not_found',
            ]);
        }

        $customer->update([
            'service_type' => $storedServiceType,
            'broadband_account_number' => $accountNumber,
        ]);

        activity(ActivityLogName::Customers->value)
            ->causedBy($request->user())
            ->performedOn($customer)
            ->event(ActivityLogEvent::AccountBound->value)
            ->withProperties([
                'service_type' => $serviceType,
                'account_number' => $accountNumber,
            ])
            ->log('broadband_account_bound');

        return back()->with('success', 'customers.account_bound');
    }

    public function unbindAccount(Request $request, User $customer): RedirectResponse
    {
        $serviceType = $customer->service_type;
        $accountNumber = $customer->broadband_account_number;

        if ($serviceType === null && $accountNumber === null) {
            abort(404);
        }

        $customer->update(['service_type' => null, 'broadband_account_number' => null]);

        activity(ActivityLogName::Customers->value)
            ->causedBy($request->user())
            ->performedOn($customer)
            ->event(ActivityLogEvent::AccountUnbound->value)
            ->withProperties([
                'service_type' => $serviceType,
                'account_number' => $accountNumber,
            ])
            ->log('broadband_account_unbound');

        return back()->with('success', 'customers.account_unbound');
    }

    public function adjustWallet(
        AdjustCustomerWalletRequest $request,
        User $customer,
        WalletAdjustmentService $adjustments,
    ): RedirectResponse {
        $relatedTransactionId = $request->filled('related_transaction_id')
            ? $request->integer('related_transaction_id')
            : null;
        $transaction = $adjustments->adjust(
            customer: $customer,
            direction: $request->string('direction')->toString(),
            amount: $request->integer('amount'),
            note: $request->string('note')->toString(),
            adminId: (int) $request->user()->getAuthIdentifier(),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            relatedTransactionId: $relatedTransactionId,
        );

        $logName = $request->string('source')->toString() === 'transactions'
            ? ActivityLogName::Transactions
            : ActivityLogName::Customers;

        activity($logName->value)
            ->causedBy($request->user())
            ->performedOn($customer)
            ->event(ActivityLogEvent::WalletAdjusted->value)
            ->withProperties([
                'transaction_no' => $transaction->transaction_no,
                'direction' => $request->string('direction')->toString(),
                'amount' => $transaction->amount,
                'note' => $transaction->note,
                'related_transaction_no' => $transaction->relatedTransaction?->transaction_no,
            ])
            ->log('wallet_adjusted');

        return back()->with('success', 'customers.wallet_adjust.success');
    }

    /**
     * @return array{id: int, name: string, phone: string, status: string, created_at: string|null}
     */
    private function customerPayload(User $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'status' => $customer->status->value,
            'created_at' => $customer->created_at?->toDateString(),
        ];
    }
}
