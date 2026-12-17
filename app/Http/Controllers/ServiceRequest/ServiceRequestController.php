<?php

namespace App\Http\Controllers\ServiceRequest;

use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\ChangePasswordRequest;
use App\Models\ChangePlanRequest;
use App\Models\FailureReport;
use App\Models\FailureType;
use App\Models\InstallationApplication;
use App\Models\RelocationRequest;
use App\Services\Package\CgNetProductCatalog;
use App\Support\FailureTypeCode;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ServiceRequestController extends Controller
{
    private const REQUEST_TYPES = [
        'installation_application' => [
            'label' => 'Broadband Applications',
            'model' => InstallationApplication::class,
            'status_enum' => RequestStatus::class,
        ],
        'failure_report' => [
            'label' => 'Failure Reports',
            'model' => FailureReport::class,
            'status_enum' => RequestStatus::class,
        ],
        'relocation' => [
            'label' => 'Relocation',
            'model' => RelocationRequest::class,
            'status_enum' => RequestStatus::class,
        ],
        'change_plan' => [
            'label' => 'Change Plan',
            'model' => ChangePlanRequest::class,
            'status_enum' => RequestStatus::class,
        ],
        'change_password' => [
            'label' => 'Change Password',
            'model' => ChangePasswordRequest::class,
            'status_enum' => RequestStatus::class,
        ],
    ];

    public function index(Request $request, CgNetProductCatalog $productCatalog): Response
    {
        $availableStatuses = $this->availableStatuses();
        $filters = $request->validate([
            'mode' => ['nullable', Rule::in(['yearly', 'date_range'])],
            'year' => ['nullable', 'integer', 'between:2000,' . now()->year],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'type' => ['nullable', Rule::in(array_keys(self::REQUEST_TYPES))],
            'status' => ['nullable', Rule::in($availableStatuses)],
        ]);

        $mode = $filters['mode'] ?? 'yearly';
        $year = (int) ($filters['year'] ?? now()->year);
        $start =
            $mode === 'yearly'
                ? Carbon::create($year, 1, 1)->startOfDay()
                : Carbon::parse($filters['from'] ?? now()->startOfMonth())->startOfDay();
        $end =
            $mode === 'yearly'
                ? Carbon::create($year, 12, 31)->endOfDay()
                : Carbon::parse($filters['to'] ?? today())->endOfDay();

        // Normalize each request table to one shape so every report metric uses the same date, type, and status filters.
        $requests = collect();
        foreach (self::REQUEST_TYPES as $type => $definition) {
            if (isset($filters['type']) && $filters['type'] !== $type) {
                continue;
            }

            $model = $definition['model'];
            $columns = ['created_at', 'status', 'service_type'];
            if ($type === 'failure_report') {
                $columns[] = 'failure_type';
            }
            if ($type === 'installation_application') {
                $columns[] = 'package_detail';
                $columns[] = 'quantity';
            }
            if ($type === 'change_plan') {
                $columns[] = 'broadband_account_number';
                $columns[] = 'current_package_detail';
                $columns[] = 'new_package_detail';
            }

            $rows = $model
                ::query()
                ->whereBetween('created_at', [$start, $end])
                ->when($filters['status'] ?? null, fn($query, string $status) => $query->where('status', $status))
                ->get($columns)
                ->map(function ($row) use ($type): array {
                    $currentPackageDetail = $type === 'change_plan' ? $row->current_package_detail : null;
                    $newPackageDetail = $type === 'change_plan' ? $row->new_package_detail : null;
                    $accountNumber = strtoupper(trim((string) ($row->broadband_account_number ?? '')));
                    $currentServiceType = str_starts_with($accountNumber, 'FTTH')
                        ? 'FTTH'
                        : (str_starts_with($accountNumber, 'CG')
                            ? 'CG Router'
                            : 'Unknown');
                    $serviceType = trim((string) $row->service_type);
                    $serviceType = in_array($serviceType, ['CG', 'CG Router'], true)
                        ? 'CG Router'
                        : ($serviceType ?: 'Unknown');
                    $packageSummary = static fn($detail): ?array => $detail === null
                        ? null
                        : [
                            'network_name' => data_get($detail, 'network_name'),
                            'speed' => data_get($detail, 'speed'),
                            'term' => data_get($detail, 'term'),
                        ];

                    return [
                        'type' => $type,
                        'created_at' => $row->created_at,
                        'status' => $row->status->value,
                        'service_type' => $serviceType,
                        'failure_type' =>
                            $type === 'failure_report'
                                ? FailureTypeCode::canonical((string) $row->failure_type)
                                : null,
                        'package_name' =>
                            $type === 'installation_application'
                                ? (trim((string) data_get($row->package_detail, 'product_name')) ?:
                                'Unknown')
                                : null,
                        'package_product_id' =>
                            $type === 'installation_application'
                                ? (trim((string) data_get($row->package_detail, 'product_id')) ?: null)
                                : null,
                        'package_speed' =>
                            $type === 'installation_application'
                                ? (trim((string) data_get($row->package_detail, 'product_speed')) ?: null)
                                : null,
                        'quantity' => $type === 'installation_application' ? (int) ($row->quantity ?? 0) : 0,
                        'current_package_detail' => $packageSummary($currentPackageDetail),
                        'new_package_detail' => $packageSummary($newPackageDetail),
                        'current_service_type' => $type === 'change_plan' ? $currentServiceType : null,
                    ];
                });

            $requests = $requests->concat($rows);
        }

        // Total requests count normalized rows created in the selected period and matching the optional type/status filters.
        // Pending requests have not left under_review; approved requests are the existing completed outcome.
        $pendingCount = $requests->where('status', 'under_review')->count();
        $completedCount = $requests->where('status', 'approved')->count();
        $cancelledCount = $requests->where('status', 'cancelled')->count();

        // Type totals group the same filtered rows by their source model; keeping every type makes zero-counts explicit.
        $requestTypes = collect(self::REQUEST_TYPES)
            ->map(
                fn(array $definition, string $type) => [
                    'type' => $type,
                    'label' => $definition['label'],
                    'count' => $requests->where('type', $type)->count(),
                ],
            )
            ->values();

        $serviceTypes = $requests
            ->countBy('service_type')
            ->map(
                fn(int $count, string $serviceType) => [
                    'service_type' => $serviceType,
                    'count' => $count,
                ],
            )
            ->sortByDesc('count')
            ->values();

        $failureTypes = collect();
        if (($filters['type'] ?? null) === 'failure_report') {
            $failureCounts = $requests->where('type', 'failure_report')->countBy('failure_type');
            $failureTypes = FailureType::withTrashed()
                ->ordered()
                ->get(['code', 'name_en', 'name_my', 'name_zh'])
                ->map(
                    fn(FailureType $failureType) => [
                        'type' => $failureType->code,
                        'name_en' => $failureType->name_en,
                        'name_my' => $failureType->name_my,
                        'name_zh' => $failureType->name_zh,
                        'count' => $failureCounts->get(FailureTypeCode::canonical($failureType->code), 0),
                    ],
                )
                ->values();
        }

        $installationPackages = collect();
        if (($filters['type'] ?? null) === 'installation_application') {
            $installationRequests = $requests->where('type', 'installation_application')->map(
                function (array $row): array {
                    $catalogType = match ($row['service_type']) {
                        'FTTH' => 'FTTH',
                        'CG', 'CG Router' => 'CG Router',
                        default => null,
                    };

                    return [...$row, 'catalog_type' => $catalogType];
                },
            );
            $catalogTypes = $installationRequests
                ->filter(fn(array $row): bool => $row['package_product_id'] !== null && $row['catalog_type'] !== null)
                ->pluck('catalog_type')
                ->unique();
            $catalogs = $catalogTypes->mapWithKeys(
                fn(string $catalogType): array => [
                    $catalogType => collect($productCatalog->productsForServiceType($catalogType))->keyBy('productID'),
                ],
            );

            $installationPackages = $installationRequests
                ->map(function (array $row) use ($catalogs): array {
                    $product = $row['package_product_id'] !== null && $row['catalog_type'] !== null
                        ? $catalogs->get($row['catalog_type'])?->get($row['package_product_id'])
                        : null;

                    return [
                        'name' => $product['productName'] ?? $row['package_name'],
                        'speed' => $product['productSpeed'] ?? $row['package_speed'],
                        'count' => 1,
                        'quantity' => $row['quantity'],
                    ];
                })
                ->groupBy(
                    fn(array $row): string => json_encode(
                        [$row['name'], $row['speed']],
                        JSON_THROW_ON_ERROR,
                    ),
                )
                ->map(
                    fn(Collection $group) => [
                        'name' => $group->first()['name'],
                        'speed' => $group->first()['speed'],
                        'count' => $group->count(),
                        'quantity' => $group->sum('quantity'),
                    ],
                )
                ->sortByDesc('count')
                ->values();
        }

        $changePlanPackages =
            ($filters['type'] ?? null) === 'change_plan'
                ? $requests
                    ->groupBy(
                        fn(array $row) => json_encode(
                            [
                                $row['current_service_type'],
                                $row['service_type'],
                                $row['current_package_detail'],
                                $row['new_package_detail'],
                            ],
                            JSON_THROW_ON_ERROR,
                        ),
                    )
                    ->map(
                        fn(Collection $group) => [
                            'current_service_type' => $group->first()['current_service_type'],
                            'service_type' => $group->first()['service_type'],
                            'current_package_detail' => $group->first()['current_package_detail'],
                            'new_package_detail' => $group->first()['new_package_detail'],
                            'count' => $group->count(),
                        ],
                    )
                    ->sortByDesc('count')
                    ->values()
                : collect();

        // Status totals use the union of statuses declared by the five request models' enums, not a guessed list.
        $requestStatuses = collect($availableStatuses)
            ->map(
                fn(string $status) => [
                    'status' => $status,
                    'label' => str($status)->replace('_', ' ')->title()->toString(),
                    'count' => $requests->where('status', $status)->count(),
                ],
            )
            ->values();

        return Inertia::render('Reports/ServiceRequestReports/Index', [
            'filters' => [
                'mode' => $mode,
                'year' => (string) $year,
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
                'type' => $filters['type'] ?? 'all',
                'status' => $filters['status'] ?? 'all',
            ],
            'years' => collect(range(now()->year, 2024))->map(
                fn(int $value) => [
                    'value' => (string) $value,
                    'label' => (string) $value,
                ],
            ),
            'statuses' => $availableStatuses,
            'summary' => [
                'total_requests' => $requests->count(),
                'pending_requests' => $pendingCount,
                'completed_requests' => $completedCount,
                'cancelled_requests' => $cancelledCount,
            ],
            'request_volume' => $this->requestVolume($requests, $start, $end, $mode),
            'request_types' => $requestTypes,
            'service_types' => $serviceTypes,
            'failure_types' => $failureTypes,
            'installation_packages' => $installationPackages,
            'change_plan_packages' => $changePlanPackages,
            'request_statuses' => $requestStatuses,
        ]);
    }

    private function availableStatuses(): array
    {
        // Preserve statuses from every request enum while removing duplicates shared by multiple models.
        return collect(self::REQUEST_TYPES)
            ->flatMap(function (array $definition): array {
                $statusEnum = $definition['status_enum'];

                return array_map(fn($status) => $status->value, $statusEnum::cases());
            })
            ->unique()
            ->values()
            ->all();
    }

    private function requestVolume(Collection $requests, Carbon $start, Carbon $end, string $mode): Collection
    {
        // Annual and long ranges use months, medium ranges use weeks, and short ranges retain daily detail.
        $rangeInDays = $start
            ->copy()
            ->startOfDay()
            ->diffInDays($end->copy()->startOfDay());
        $granularity = $mode === 'yearly' || $rangeInDays > 62 ? 'month' : ($rangeInDays > 14 ? 'week' : 'day');
        $totals = [];

        foreach ($requests as $row) {
            $createdAt = $row['created_at'];
            $key = match ($granularity) {
                'month' => $createdAt->format('Y-m'),
                'week' => $createdAt->copy()->startOfWeek()->toDateString(),
                default => $createdAt->toDateString(),
            };
            $totals[$key] = ($totals[$key] ?? 0) + 1;
        }

        $series = collect();
        $cursor = match ($granularity) {
            'month' => $start->copy()->startOfMonth(),
            'week' => $start->copy()->startOfWeek(),
            default => $start->copy()->startOfDay(),
        };
        $last = match ($granularity) {
            'month' => $end->copy()->startOfMonth(),
            'week' => $end->copy()->startOfWeek(),
            default => $end->copy()->startOfDay(),
        };

        while ($cursor->lte($last)) {
            $key = match ($granularity) {
                'month' => $cursor->format('Y-m'),
                default => $cursor->toDateString(),
            };
            $label = match ($granularity) {
                'month' => $cursor->format('M Y'),
                'week' => $cursor->format('M j') . ' - ' . $cursor->copy()->endOfWeek()->format('M j'),
                default => $cursor->format('M j'),
            };

            $series->push(['label' => $label, 'requests' => $totals[$key] ?? 0]);
            $cursor = match ($granularity) {
                'month' => $cursor->addMonth(),
                'week' => $cursor->addWeek(),
                default => $cursor->addDay(),
            };
        }

        return $series->values();
    }
}
