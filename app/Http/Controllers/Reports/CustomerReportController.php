<?php

namespace App\Http\Controllers\Reports;

use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Enums\PackageOrderStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Jobs\WarmCustomerReportAccountCache;
use App\Models\CgNetProduct;
use App\Models\LedgerTransaction;
use App\Models\PackageOrder;
use App\Models\User;
use App\Models\Wallet;
use App\Services\BroarbandAccount\AccountInfoService;
use App\Services\BroarbandAccount\BroadbandApiException;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerReportController extends Controller
{
    public function index(Request $request, AccountInfoService $accountInfoService): Response
    {
        $filters = $request->validate([
            'mode' => ['nullable', Rule::in(['yearly', 'date_range'])],
            'year' => ['nullable', 'integer', 'between:2000,' . now()->year],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $mode = $filters['mode'] ?? (isset($filters['from']) || isset($filters['to']) ? 'date_range' : 'yearly');
        $year = (int) ($filters['year'] ?? now()->year);
        [$fromDate, $toDate] = $this->resolveDateRange($filters, $mode, $year);

        $filters = [
            'mode' => $mode,
            'year' => (string) $year,
            'from' => $fromDate,
            'to' => $toDate,
        ];

        $dateScopedUsers = $this->dateScopedUsers($filters);
        $statusCounts = (clone $dateScopedUsers)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $connectedUsers = (clone $dateScopedUsers)->whereNotNull('broadband_account_number')->count();
        $totalWalletPoints = (int) Wallet::query()
            ->whereIn('user_id', (clone $dateScopedUsers)->select('users.id'))
            ->sum('balance');
        $reportUsers = (clone $dateScopedUsers)->get([
            'users.id',
            'users.service_type',
            'users.broadband_account_number',
        ]);
        $serviceDistribution = $this->serviceDistribution($reportUsers);
        $networkDistributions = $this->networkDistributions($reportUsers, $accountInfoService, $filters);
        $customerGrowth = $this->customerGrowth();

        return Inertia::render('Reports/CustomerReports/Index', [
            'filters' => $filters,
            'years' => collect(range(now()->year, 2024))->map(
                fn(int $value) => ['value' => (string) $value, 'label' => (string) $value],
            ),
            'summary' => [
                'total_users' => (int) $statusCounts->sum(),
                'active_users' => (int) ($statusCounts[UserStatus::Active->value] ?? 0),
                'suspended_users' => (int) ($statusCounts[UserStatus::Suspended->value] ?? 0),
                'connected_users' => $connectedUsers,
                'not_connected_users' => (int) $statusCounts->sum() - $connectedUsers,
                'total_wallet_points' => $totalWalletPoints,
            ],
            'service_distribution' => $serviceDistribution,
            'network_distributions' => $networkDistributions,
            'customer_growth' => $customerGrowth,
        ]);
    }

    /** @param array{from: string, to: string} $filters */
    private function dateScopedUsers(array $filters): Builder
    {
        return User::query()
            ->when(
                $filters['from'] !== '',
                fn(Builder $query) => $query->where('created_at', '>=', $filters['from']),
            )
            ->when(
                $filters['to'] !== '',
                fn(Builder $query) => $query->where(
                    'created_at',
                    '<',
                    Carbon::parse($filters['to'])->addDay()->toDateString(),
                ),
            );
    }

    /**
     * @param  Collection<int, CgNetProduct>  $products
     */
    private function catalogProductForService(
        Collection $products,
        ?string $snapshotLine,
        string $serviceType,
    ): ?CgNetProduct {
        if ($products->isEmpty()) {
            return null;
        }

        $candidates = $products;
        $catalogType = $this->catalogTypeForServiceType($serviceType);
        if ($catalogType !== null) {
            $candidates = $candidates->filter(
                fn(CgNetProduct $product) => $this->catalogTypeForServiceType($product->type) === $catalogType,
            );
            if ($candidates->isEmpty()) {
                return null;
            }
        }

        if ($snapshotLine !== null) {
            $matchingLine = $candidates->filter(
                fn(CgNetProduct $product) => trim($product->product_line) === $snapshotLine,
            );
            if ($matchingLine->isNotEmpty()) {
                $candidates = $matchingLine;
            }
        }

        return $candidates->count() === 1 ? $candidates->first() : null;
    }

    private function catalogTypeForServiceType(string $serviceType): ?string
    {
        return match (strtoupper(trim($serviceType))) {
            'FTTH' => 'FTTH',
            'CG', 'CG ROUTER' => 'CG',
            'CG-NET', 'CG_NET' => 'CG_NET',
            default => null,
        };
    }

    /**
     * @param  Collection<int, User>  $users
     * @return list<array{name: string, value: int, percentage: float}>
     */
    private function serviceDistribution(Collection $users): array
    {
        $distribution = [];
        foreach ($users as $user) {
            $serviceType = trim((string) $user->service_type);
            if ($serviceType === '') {
                $serviceType = $this->inferServiceTypeFromAccount($user->broadband_account_number);
            }

            $name = match (strtoupper(trim((string) $serviceType))) {
                'CG', 'CG ROUTER' => 'CG Router',
                'CG_NET', 'CG-NET' => 'CG-Net',
                default => trim((string) $serviceType) ?: 'Unknown',
            };
            $distribution[$name] = ($distribution[$name] ?? 0) + 1;
        }

        arsort($distribution);
        $total = array_sum($distribution);

        return collect($distribution)
            ->map(
                fn(int $count, string $name) => [
                    'name' => $name,
                    'value' => $count,
                    'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
                ],
            )
            ->values()
            ->all();
    }

    private function inferServiceTypeFromAccount(?string $accountNumber): ?string
    {
        $accountNumber = strtoupper(trim((string) $accountNumber));

        return match (true) {
            str_starts_with($accountNumber, 'FTTH') => 'FTTH',
            str_starts_with($accountNumber, 'CG') => 'CG Router',
            default => null,
        };
    }

    /**
     * @return list<array{label: string, customers: int}>
     */
    private function customerGrowth(): array
    {
        $startYear = max(2026, now()->year);
        $endYear = $startYear + 4;
        $growth = [];

        for ($trendYear = $startYear; $trendYear <= $endYear; $trendYear++) {
            $growth[] = [
                'label' => (string) $trendYear,
                'customers' => User::query()
                    ->where('created_at', '>=', Carbon::create($trendYear, 1, 1)->startOfDay())
                    ->where('created_at', '<', Carbon::create($trendYear + 1, 1, 1)->startOfDay())
                    ->count(),
            ];
        }

        return $growth;
    }

    /**
     * @param  array{from: string, to: string}  $filters
     * @return array{
     *     ftth: list<array{name: string, value: int}>,
     *     cg_net: list<array{name: string, value: int}>,
     *     cg_router: list<array{name: string, value: int}>
     * }
     */
    private function networkDistributions(
        Collection $users,
        AccountInfoService $accountInfoService,
        array $filters,
    ): array {
        $locale = app()->getLocale();
        $counts = [
            'ftth' => [],
            'cg_net' => [],
            'cg_router' => [],
        ];
        $catalogProducts = CgNetProduct::query()->get([
            'product_id',
            'type',
            'product_line',
            'product_line_en',
            'product_line_my',
            'product_line_zh',
        ]);
        $catalogProductsById = $catalogProducts->groupBy('product_id');
        $userIds = $this->dateScopedUsers($filters)->select('users.id');

        foreach ($catalogProducts as $product) {
            $chartKey = $this->networkChartKey($this->catalogTypeForServiceType($product->type));
            if ($chartKey === null) {
                continue;
            }

            $networkName = $this->catalogNetworkName($product, $locale);
            if ($networkName !== '') {
                $counts[$chartKey][$networkName] = 0;
            }
        }

        if ($users->isNotEmpty()) {
            $internetTransactions = LedgerTransaction::query()
                ->select([
                    'ledger_transactions.id',
                    'bill_payments.product_id',
                    'bill_payments.snapshot',
                    'ledger_transactions.type as transaction_type',
                    'wallets.user_id as user_id',
                ])
                ->join('bill_payments', 'bill_payments.ledger_transaction_id', '=', 'ledger_transactions.id')
                ->join('wallets', 'wallets.id', '=', 'ledger_transactions.wallet_id')
                ->whereIn('wallets.user_id', $userIds)
                ->whereNull('wallets.deleted_at')
                ->where('ledger_transactions.status', LedgerTransactionStatus::Completed->value)
                ->whereIn('ledger_transactions.type', LedgerTransactionType::internetBillValues())
                ->orderByDesc('ledger_transactions.created_at')
                ->orderByDesc('ledger_transactions.id')
                ->get();

            $countedUsers = [];
            foreach ($internetTransactions as $transaction) {
                $userId = (int) $transaction->user_id;
                $serviceType = match ($transaction->transaction_type) {
                    LedgerTransactionType::CgBill->value => 'CG',
                    LedgerTransactionType::FtthBill->value => 'FTTH',
                    default => '',
                };
                $transactionChartKey = $this->networkChartKey(
                    $this->catalogTypeForServiceType($serviceType),
                );
                if ($transactionChartKey === null || isset($countedUsers[$transactionChartKey][$userId])) {
                    continue;
                }

                $snapshot = $transaction->snapshot;
                if (is_string($snapshot)) {
                    $snapshot = json_decode($snapshot, true);
                }
                $snapshotLine =
                    is_array($snapshot) && is_string($snapshot['product_line'] ?? null)
                        ? trim($snapshot['product_line'])
                        : null;
                $snapshotLine = $snapshotLine === '' ? null : $snapshotLine;
                $catalogProduct = $this->catalogProductForService(
                    $catalogProductsById->get($transaction->product_id, collect()),
                    $snapshotLine,
                    $serviceType,
                );
                if ($catalogProduct === null) {
                    continue;
                }

                $this->countNetworkProduct(
                    $counts,
                    $countedUsers,
                    $transactionChartKey,
                    $userId,
                    $catalogProduct,
                    $locale,
                );
            }

            $packageOrders = PackageOrder::query()
                ->select([
                    'package_orders.user_id',
                    'package_orders.product_id',
                    'package_orders.snapshot',
                ])
                ->whereIn('package_orders.user_id', $userIds)
                ->where('package_orders.status', PackageOrderStatus::Completed->value)
                ->orderByDesc('package_orders.created_at')
                ->orderByDesc('package_orders.id')
                ->get();

            foreach ($packageOrders as $packageOrder) {
                $userId = (int) $packageOrder->user_id;
                $snapshotLine =
                    is_array($packageOrder->snapshot) && is_string($packageOrder->snapshot['product_line'] ?? null)
                        ? trim($packageOrder->snapshot['product_line'])
                        : null;
                $snapshotLine = $snapshotLine === '' ? null : $snapshotLine;
                $catalogProduct = $this->catalogProductForService(
                    $catalogProductsById->get($packageOrder->product_id, collect()),
                    $snapshotLine,
                    '',
                );
                if ($catalogProduct === null) {
                    continue;
                }

                $chartKey = $this->networkChartKey($this->catalogTypeForServiceType($catalogProduct->type));
                if ($chartKey === null || isset($countedUsers[$chartKey][$userId])) {
                    continue;
                }

                $this->countNetworkProduct($counts, $countedUsers, $chartKey, $userId, $catalogProduct, $locale);
            }

            $accountLookups = [];
            foreach ($users as $user) {
                $userId = (int) $user->id;
                if (trim((string) $user->broadband_account_number) === '') {
                    continue;
                }

                $serviceType = trim((string) $user->service_type);
                if ($serviceType === '') {
                    $serviceType = (string) $this->inferServiceTypeFromAccount($user->broadband_account_number);
                }
                $chartKey = $this->networkChartKey($this->catalogTypeForServiceType($serviceType));
                if ($chartKey !== null && !isset($countedUsers[$chartKey][$userId])) {
                    $accountNumber = trim((string) $user->broadband_account_number);
                    $cacheKey = 'customer-report:account-product:' . hash(
                        'sha256',
                        strtoupper($serviceType) . ':' . $accountNumber,
                    );
                    $cachedProductId = Cache::get($cacheKey);
                    if (is_string($cachedProductId)) {
                        $catalogProduct = $cachedProductId !== ''
                            ? $this->catalogProductForService(
                                $catalogProductsById->get($cachedProductId, collect()),
                                null,
                                $serviceType,
                            )
                            : null;
                        if ($catalogProduct !== null) {
                            $this->countNetworkProduct(
                                $counts,
                                $countedUsers,
                                $chartKey,
                                $userId,
                                $catalogProduct,
                                $locale,
                            );
                        }
                        continue;
                    }

                    $accountLookups[$userId] = [
                        'service_type' => $serviceType,
                        'account' => $accountNumber,
                        'cache_key' => $cacheKey,
                        'chart_key' => $chartKey,
                    ];
                }
            }

            if ($accountLookups !== [] && config('queue.default') === 'sync') {
                foreach ($accountLookups as $userId => $lookup) {
                    try {
                        $account = $accountInfoService->findAccount(
                            $lookup['service_type'],
                            $lookup['account'],
                        );
                    } catch (ConnectionException | BroadbandApiException) {
                        continue;
                    }

                    $productId = is_array($account) ? ($account['productID'] ?? null) : null;
                    $productId = is_string($productId) || is_int($productId) ? trim((string) $productId) : '';
                    Cache::put($lookup['cache_key'], $productId, now()->addHours(24));
                    if ($productId === '') {
                        continue;
                    }

                    $catalogProduct = $this->catalogProductForService(
                        $catalogProductsById->get($productId, collect()),
                        null,
                        $lookup['service_type'],
                    );
                    if ($catalogProduct !== null) {
                        $this->countNetworkProduct(
                            $counts,
                            $countedUsers,
                            $lookup['chart_key'],
                            (int) $userId,
                            $catalogProduct,
                            $locale,
                        );
                    }
                }
            } elseif ($accountLookups !== []) {
                $warmLookups = [];
                foreach ($accountLookups as $lookup) {
                    $warmKey = 'customer-report:account-warm:' . hash(
                        'sha256',
                        $lookup['service_type'] . ':' . $lookup['account'],
                    );
                    if (Cache::add($warmKey, true, now()->addMinutes(5))) {
                        $warmLookups[] = [
                            'service_type' => $lookup['service_type'],
                            'account' => $lookup['account'],
                            'cache_key' => $lookup['cache_key'],
                        ];
                    }
                }

                if ($warmLookups !== []) {
                    WarmCustomerReportAccountCache::dispatch($warmLookups);
                }
            }
        }

        $distributions = [];
        foreach ($counts as $chartKey => $typeCounts) {
            arsort($typeCounts);

            $distributions[$chartKey] = collect($typeCounts)
                ->map(
                    fn(int $count, string $name) => [
                        'name' => $name,
                        'value' => $count,
                    ],
                )
                ->values()
                ->all();
        }

        return $distributions;
    }

    /**
     * @param  array<string, array<string, int>>  $counts
     * @param  array<string, array<int, true>>  $countedUsers
     */
    private function countNetworkProduct(
        array &$counts,
        array &$countedUsers,
        string $chartKey,
        int $userId,
        CgNetProduct $product,
        string $locale,
    ): void {
        if (isset($countedUsers[$chartKey][$userId])) {
            return;
        }

        $networkName = $this->catalogNetworkName($product, $locale);
        if ($networkName === '') {
            return;
        }

        $counts[$chartKey][$networkName] = ($counts[$chartKey][$networkName] ?? 0) + 1;
        $countedUsers[$chartKey][$userId] = true;
    }

    private function networkChartKey(?string $catalogType): ?string
    {
        return match ($catalogType) {
            'FTTH' => 'ftth',
            'CG_NET' => 'cg_net',
            'CG' => 'cg_router',
            default => null,
        };
    }

    private function catalogNetworkName(CgNetProduct $product, string $locale): string
    {
        $originalName = trim((string) $product->product_line);
        $localizedName = trim((string) match ($locale) {
            'my' => $product->product_line_my,
            'zh' => $product->product_line_zh,
            default => $product->product_line_en,
        });

        if ($localizedName === '' || $localizedName === $originalName) {
            return $originalName !== '' ? $originalName : $localizedName;
        }

        if ($originalName === '') {
            return $localizedName;
        }

        return "{$originalName}({$localizedName})";
    }

    /** @return array{0: string, 1: string} */
    private function resolveDateRange(array $filters, string $mode, int $year): array
    {
        if ($mode === 'yearly') {
            return [Carbon::create($year, 1, 1)->toDateString(), Carbon::create($year, 12, 31)->toDateString()];
        }

        $from = $filters['from'] ?? now()->startOfMonth()->toDateString();
        $to = $filters['to'] ?? today()->toDateString();

        return [$from, $to];
    }
}
