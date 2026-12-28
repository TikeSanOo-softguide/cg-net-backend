<?php

namespace App\Http\Controllers\Package;

use App\Enums\ActivityLogEvent;
use App\Enums\ActivityLogName;
use App\Enums\CustomerPackageStatus;
use App\Enums\PackageOrderStatus;
use App\Exceptions\PackageOrderReviewConflict;
use App\Exports\PackageOrderExport;
use App\Http\Controllers\Controller;
use App\Models\CgNetProduct;
use App\Models\PackageOrder;
use App\Services\AdminNotification\AdminNotificationReadStatus;
use App\Services\Package\BuyPackageService;
use App\Support\AppPermissions;
use App\Support\NavigationStack;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

class PackageOrderController extends Controller
{
    public function index(Request $request, AdminNotificationReadStatus $readStatus): Response
    {
        $filters = $this->filters($request);
        $returnTo = $request->query('return_to');
        $canViewPassword = $request->user()->can(AppPermissions::PackageOrderViewPassword);

        $orders = $this->query($filters)->paginate(15)->withQueryString();

        $unreadOrderIds = $readStatus->unreadReferenceIds(
            (int) $request->user()->getAuthIdentifier(),
            'package_order',
            $orders->getCollection()->pluck('id')->all(),
        );
        $orders->through(function (PackageOrder $order) use ($unreadOrderIds, $canViewPassword): array {
            $customerPackage = $order->customerPackage;
            $customerPackageData = null;

            if ($customerPackage !== null) {
                $customerPackageStatus = $customerPackage->status;

                if (
                    $customerPackageStatus === CustomerPackageStatus::Active &&
                    $customerPackage->expires_at !== null &&
                    $customerPackage->expires_at->lte(now())
                ) {
                    $customerPackageStatus = CustomerPackageStatus::Expired;
                }

                $customerPackageData = [
                    'status' => $customerPackageStatus->value,
                    'starts_at' => $customerPackage->starts_at,
                    'expires_at' => $customerPackage->expires_at,
                ];
            }

            return [
                'id' => $order->id,
                'notification_unread' => in_array($order->id, $unreadOrderIds, true),
                'order_no' => $order->order_no,
                'cg_net_account' => $order->account,
                'activation_password' => $canViewPassword ? $order->activation_password : null,
                'customer' => [
                    'id' => $order->user?->id,
                    'name' => $order->user?->name,
                    'phone' => $order->user?->phone,
                ],
                'package' => $order->snapshot['product_name'] ?? null,
                'amount' => (string) ($order->snapshot['price'] ?? ($order->ledgerTransaction?->amount ?? '0.00')),
                'status' => (string) $order->getRawOriginal('status'),
                'activation_result_code' => $order->activation_result_code,
                'failure_reason' => $order->failure_reason,
                'transaction_no' => $order->ledgerTransaction?->transaction_no,
                'created_at' => $order->created_at,
                'completed_at' => $order->completed_at,
                'snapshot' => $order->snapshot,
                'external_response' => $order->external_response,
                'ledger_note' => $order->ledgerTransaction?->note,
                'resolved_by' => $order->ledgerTransaction?->resolved_by,
                'resolved_by_name' => $order->ledgerTransaction?->resolvedBy?->username,
                'resolved_at' => $order->ledgerTransaction?->resolved_at?->toISOString(),
                'customer_package' => $customerPackageData,
            ];
        });

        $packages = CgNetProduct::query()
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
            ->map(
                fn(CgNetProduct $product): array => [
                    'id' => $product->id,
                    'type' => $product->type,
                    'product_id' => $product->product_id,
                    'sort_order' => $product->sort_order,
                    'product_name' => $product->product_name,
                    'product_name_en' => $product->product_name_en,
                    'product_name_my' => $product->product_name_my,
                    'product_name_zh' => $product->product_name_zh,
                ],
            )
            ->values();

        $props = [
            'orders' => $orders,
            'search' => $filters['search'],
            'filters' => [
                'product_id' => $filters['product_id'],
                'status' => $filters['status'],
                'from' => $filters['from'],
                'to' => $filters['to'],
            ],
            'filter_options' => [
                'packages' => $packages,
                'statuses' => array_map(
                    fn(PackageOrderStatus $status): string => $status->value,
                    PackageOrderStatus::cases(),
                ),
            ],
            'open_order_id' => $filters['open_order_id'],
            'canViewPassword' => $canViewPassword,
        ];

        if ($request->query->has('return_to')) {
            $props['return_to'] = is_string($returnTo) ? NavigationStack::sanitize($returnTo) : null;
        }

        return Inertia::render('PackageOrders/Index', $props);
    }

    public function export(Request $request)
    {
        return Excel::download(
            new PackageOrderExport($this->query($this->filters($request))),
            'package_orders_' . now()->format('Ymd_His') . '.xlsx',
        );
    }

    public function resolveReview(
        Request $request,
        PackageOrder $packageOrder,
        BuyPackageService $packages,
    ): RedirectResponse {
        $validated = $request->validate([
            'note' => ['required', 'string', 'max:500'],
        ]);

        try {
            $packages->resolveReviewSuccessfully(
                $packageOrder,
                (int) $request->user()->getAuthIdentifier(),
                $validated['note'],
            );
        } catch (PackageOrderReviewConflict) {
            return back()->with('error', 'package_orders.review_unavailable');
        }

        activity(ActivityLogName::PackageOrders->value)
            ->causedBy($request->user())
            ->performedOn($packageOrder)
            ->event(ActivityLogEvent::MarkedCompleted->value)
            ->withProperties([
                'from_status' => PackageOrderStatus::Review->value,
                'to_status' => PackageOrderStatus::Completed->value,
            ])
            ->log('package_order_completed');

        return back()->with('success', 'package_orders.review_completed');
    }

    public function refundReview(
        Request $request,
        PackageOrder $packageOrder,
        BuyPackageService $packages,
    ): RedirectResponse {
        $validated = $request->validate([
            'note' => ['required', 'string', 'max:500'],
        ]);

        try {
            $packages->refundReview(
                $packageOrder,
                (int) $request->user()->getAuthIdentifier(),
                $validated['note'],
                $request->ip(),
                $request->userAgent(),
            );
        } catch (PackageOrderReviewConflict) {
            return back()->with('error', 'package_orders.review_unavailable');
        }

        activity(ActivityLogName::PackageOrders->value)
            ->causedBy($request->user())
            ->performedOn($packageOrder)
            ->event(ActivityLogEvent::Refunded->value)
            ->withProperties([
                'from_status' => PackageOrderStatus::Review->value,
                'to_status' => PackageOrderStatus::Failed->value,
            ])
            ->log('package_order_refunded');

        return back()->with('success', 'package_orders.review_refunded');
    }

    /**
     * @return array{search: string, open_order_id: ?int, product_id: string, status: string, from: string, to: string}
     */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search', '')),
            'open_order_id' => $request->integer('open_package_order') ?: null,
            'product_id' => trim($request->string('product_id')->toString()),
            'status' => PackageOrderStatus::tryFrom((string) $request->query('status', ''))?->value ?? '',
            'from' => $request->query('from') === '' ? '' : $request->date('from')?->toDateString() ?? '',
            'to' => $request->query('to') === '' ? '' : $request->date('to')?->toDateString() ?? '',
        ];
    }

    /**
     * @param  array{search: string, open_order_id: ?int, product_id: string, status: string, from: string, to: string}  $filters
     */
    private function query(array $filters): Builder
    {
        $openOrderId = $filters['open_order_id'];

        return PackageOrder::query()
            ->with([
                'user:id,name,phone',
                'ledgerTransaction:id,transaction_no,amount,note,resolved_by,resolved_at',
                'ledgerTransaction.resolvedBy:id,username',
                'customerPackage:id,package_order_id,status,starts_at,expires_at',
            ])
            ->when($openOrderId, fn(Builder $query) => $query->whereKey($openOrderId))
            ->when(
                !$openOrderId && $filters['product_id'] !== '',
                fn(Builder $query) => $query->where('product_id', $filters['product_id']),
            )
            ->when(
                !$openOrderId && $filters['status'] !== '',
                fn(Builder $query) => $query->where('status', $filters['status']),
            )
            ->when(
                !$openOrderId && $filters['from'] !== '',
                fn(Builder $query) => $query->whereDate('package_orders.created_at', '>=', $filters['from']),
            )
            ->when(
                !$openOrderId && $filters['to'] !== '',
                fn(Builder $query) => $query->whereDate('package_orders.created_at', '<=', $filters['to']),
            )
            ->when(!$openOrderId && $filters['search'] !== '', function (Builder $query) use ($filters): void {
                $query->where(function (Builder $searchQuery) use ($filters): void {
                    $search = $filters['search'];
                    $searchQuery
                        ->where('package_orders.id', is_numeric($search) ? (int) $search : -1)
                        ->orWhereLike('package_orders.order_no', "%{$search}%")
                        ->orWhereLike('package_orders.account', "%{$search}%")
                        ->orWhereHas('user', function (Builder $userQuery) use ($search): void {
                            $userQuery->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%");
                        })
                        ->orWhereHas(
                            'package',
                            fn(Builder $packageQuery) => $packageQuery->where(
                                'id',
                                is_numeric($search) ? (int) $search : -1,
                            ),
                        )
                        ->orWhereHas(
                            'ledgerTransaction',
                            fn(Builder $transactionQuery) => $transactionQuery->whereLike(
                                'transaction_no',
                                "%{$search}%",
                            ),
                        );
                });
            })
            ->latest('package_orders.id');
    }
}
