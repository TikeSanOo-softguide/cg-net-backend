<?php

namespace App\Http\Controllers\Reports;

use App\Enums\UserStatus;
use App\Enums\CustomerPackageStatus;
use App\Http\Controllers\Controller;
use App\Models\CustomerPackage;
use App\Models\User;
use App\Models\Wallet;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerReportController extends Controller
{
    public function index(Request $request): Response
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
        $serviceDistribution = $this->serviceDistribution(clone $dateScopedUsers);
        $networkDistribution = $this->networkDistribution(clone $dateScopedUsers);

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
            'network_distribution' => $networkDistribution,
        ]);
    }

    /** @param array{from: string, to: string} $filters */
    private function dateScopedUsers(array $filters): Builder
    {
        return User::query()
            ->when(
                $filters['from'] !== '',
                fn(Builder $query) => $query->whereDate('created_at', '>=', $filters['from']),
            )
            ->when($filters['to'] !== '', fn(Builder $query) => $query->whereDate('created_at', '<=', $filters['to']));
    }

    /** @return list<array{name: string, value: int, percentage: float}> */
    private function serviceDistribution(Builder $users): array
    {
        $counts = $users
            ->selectRaw('COALESCE(service_type, ?) as service_type, COUNT(*) as aggregate', [''])
            ->groupBy('service_type')
            ->pluck('aggregate', 'service_type');

        $distribution = [];
        foreach ($counts as $serviceType => $count) {
            $value = trim((string) $serviceType);
            $name = $value === '' ? 'Unknown' : $value;
            $distribution[$name] = ($distribution[$name] ?? 0) + (int) $count;
        }

        arsort($distribution);
        $total = array_sum($distribution);

        return collect($distribution)
            ->map(fn(int $count, string $name) => [
                'name' => $name,
                'value' => $count,
                'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
            ])
            ->values()
            ->all();
    }

    /** @return list<array{name: string, value: int, percentage: float}> */
    private function networkDistribution(Builder $users): array
    {
        $userIds = $users->pluck('users.id')->all();
        if ($userIds === []) {
            return [];
        }

        $locale = app()->getLocale();
        $packages = CustomerPackage::query()
            ->whereIn('user_id', $userIds)
            ->where('status', CustomerPackageStatus::Active->value)
            ->with(['package.network', 'packageOrder:id,snapshot'])
            ->orderByDesc('starts_at')
            ->orderByDesc('created_at')
            ->get();

        $lineByUser = [];
        foreach ($packages as $customerPackage) {
            $userId = (int) $customerPackage->user_id;
            if (isset($lineByUser[$userId])) {
                continue;
            }

            $network = $customerPackage->package?->network;
            $name = $network
                ? match ($locale) {
                    'my' => $network->name_my ?: $network->name_en,
                    'zh' => $network->name_zh ?: $network->name_en,
                    default => $network->name_en,
                }
                : null;

            if (!$name) {
                $snapshot = $customerPackage->packageOrder?->snapshot;
                $snapshotLine = is_array($snapshot) ? ($snapshot['product_line'] ?? null) : null;
                $name = is_string($snapshotLine) && trim($snapshotLine) !== '' ? trim($snapshotLine) : 'Unknown';
            }

            $lineByUser[$userId] = trim((string) $name);
        }

        $counts = [];
        foreach ($userIds as $userId) {
            $line = $lineByUser[(int) $userId] ?? 'Unknown';
            $counts[$line] = ($counts[$line] ?? 0) + 1;
        }

        arsort($counts);
        $total = array_sum($counts);

        return collect($counts)
            ->map(fn(int $count, string $name) => [
                'name' => $name,
                'value' => $count,
                'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
            ])
            ->values()
            ->all();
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
