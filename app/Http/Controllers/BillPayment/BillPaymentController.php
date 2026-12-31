<?php

namespace App\Http\Controllers\BillPayment;

use App\Enums\ActivityLogEvent;
use App\Enums\ActivityLogName;
use App\Enums\BillPaymentStatus;
use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Exceptions\InternetBillPaymentReviewConflict;
use App\Exports\BillPaymentExport;
use App\Http\Controllers\Controller;
use App\Models\BillPayment;
use App\Models\CgNetProduct;
use App\Services\AdminNotification\AdminNotificationReadStatus;
use App\Services\InternetBill\InternetBillPaymentService;
use App\Support\NavigationStack;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

class BillPaymentController extends Controller
{
    public function index(Request $request, AdminNotificationReadStatus $readStatus): Response
    {
        $filters = $this->filters($request);
        $payments = $this->query($filters)->paginate(15)->withQueryString();
        $unreadPaymentIds = $readStatus->unreadReferenceIds(
            (int) $request->user()->getAuthIdentifier(),
            'bill_payment',
            $payments->getCollection()->pluck('id')->all(),
        );
        $payments->through(function (BillPayment $payment) use ($unreadPaymentIds): array {
            $transaction = $payment->ledgerTransaction;
            $customer = $transaction?->wallet?->user;

            return [
                'id' => $payment->id,
                'notification_unread' => in_array($payment->id, $unreadPaymentIds, true),
                'ledger_transaction_id' => $payment->ledger_transaction_id,
                'transaction_no' => $transaction?->transaction_no,
                'amount' => $transaction?->amount,
                'customer_id' => $customer?->id,
                'customer_name' => $customer?->name,
                'customer_phone' => $customer?->phone,
                'broadband_account_number' => $payment->broadband_account_number,
                'package' => is_array($payment->snapshot) ? $payment->snapshot['product_name'] ?? null : null,
                'order_no' => $payment->order_no,
                'service_type' => $payment->service_type,
                'product_id' => $payment->product_id,
                'product_price' => $payment->product_price,
                'snapshot' => $payment->snapshot,
                'remark' => $payment->remark,
                'ledger_note' => $transaction?->note,
                'resolved_by' => $transaction?->resolved_by,
                'resolved_by_name' => $transaction?->resolvedBy?->username,
                'resolved_at' => $transaction?->resolved_at?->toISOString(),
                'status' => $payment->status->value,
                'external_response' => $payment->external_response,
                'created_at' => $payment->created_at?->toIso8601String(),
                'confirmed_at' => $payment->confirmed_at?->toIso8601String(),
            ];
        });

        $props = [
            'payments' => $payments,
            'filters' => $filters,
            'statuses' => array_column(BillPaymentStatus::cases(), 'value'),
            'products' => $this->productOptions($filters['service_type']),
        ];

        if ($request->query->has('return_to')) {
            $returnTo = $request->query('return_to');
            $props['return_to'] = is_string($returnTo) ? NavigationStack::sanitize($returnTo) : null;
        }

        return Inertia::render('BillPayment/BillPayment/Index', $props);
    }

    public function export(Request $request)
    {
        $filters = $this->filters($request);

        return Excel::download(
            new BillPaymentExport($this->query($filters)),
            'recharge_orders_' . now()->format('Ymd_His') . '.xlsx',
        );
    }

    public function resolveReview(
        Request $request,
        BillPayment $billPayment,
        InternetBillPaymentService $payments,
    ): RedirectResponse {
        $transaction = $billPayment->ledgerTransaction;
        if ($transaction === null) {
            return back()->with('error', 'transactions.review_unavailable');
        }

        $validated = $request->validate([
            'note' => ['required', 'string', 'max:500'],
        ]);

        try {
            $payments->resolveReviewSuccessfully(
                $transaction,
                (int) $request->user()->getAuthIdentifier(),
                $validated['note'],
            );
        } catch (InternetBillPaymentReviewConflict) {
            return back()->with('error', 'transactions.review_unavailable');
        }

        activity(ActivityLogName::BillPayments->value)
            ->causedBy($request->user())
            ->performedOn($billPayment)
            ->event(ActivityLogEvent::MarkedCompleted->value)
            ->withProperties([
                'from_status' => LedgerTransactionStatus::Review->value,
                'to_status' => LedgerTransactionStatus::Completed->value,
            ])
            ->log('recharge_order_completed');

        return back()->with('success', 'transactions.review_completed');
    }

    public function refundReview(
        Request $request,
        BillPayment $billPayment,
        InternetBillPaymentService $payments,
    ): RedirectResponse {
        $transaction = $billPayment->ledgerTransaction;
        $user = $transaction?->wallet?->user;
        if ($transaction === null || $user === null) {
            return back()->with('error', 'transactions.review_unavailable');
        }

        $validated = $request->validate([
            'note' => ['required', 'string', 'max:500'],
        ]);

        try {
            $payments->refundReviewPayment(
                $transaction,
                $user,
                (int) $request->user()->getAuthIdentifier(),
                $validated['note'],
                $request->ip(),
                $request->userAgent(),
            );
        } catch (InternetBillPaymentReviewConflict) {
            return back()->with('error', 'transactions.review_unavailable');
        }

        activity(ActivityLogName::BillPayments->value)
            ->causedBy($request->user())
            ->performedOn($billPayment)
            ->event(ActivityLogEvent::Refunded->value)
            ->withProperties([
                'from_status' => LedgerTransactionStatus::Review->value,
                'to_status' => LedgerTransactionStatus::Failed->value,
            ])
            ->log('recharge_order_refunded');

        return back()->with('success', 'transactions.review_refunded');
    }

    /** @return array{search: string, status: string, service_type: string, product_id: string, payment_id: int, from: string, to: string} */
    private function filters(Request $request): array
    {
        $serviceType = $request->string('service_type')->toString();

        return [
            'search' => trim($request->string('search')->toString()),
            'status' => $request->string('status')->toString(),
            'service_type' => in_array($serviceType, ['FTTH', 'CG'], true) ? $serviceType : '',
            'product_id' => trim($request->string('product_id')->toString()),
            'payment_id' => max(0, $request->integer('payment_id')),
            'from' => $request->query('from') === '' ? '' : $request->date('from')?->toDateString() ?? '',
            'to' => $request->query('to') === '' ? '' : $request->date('to')?->toDateString() ?? '',
        ];
    }

    /** @return list<array{id: int, type: string, product_id: string, sort_order: int, product_name: string, product_name_en: ?string, product_name_my: ?string, product_name_zh: ?string}> */
    private function productOptions(string $serviceType): array
    {
        $productTypes = match ($serviceType) {
            'FTTH' => ['FTTH'],
            'CG' => ['CG', 'CG Router'],
            default => ['FTTH', 'CG', 'CG Router'],
        };
        $products = CgNetProduct::query()
            ->whereIn('type', $productTypes)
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
            ->keyBy('product_id');

        return $products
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
            ->values()
            ->all();
    }

    /** @param array{search: string, status: string, service_type: string, product_id: string, payment_id: int, from: string, to: string} $filters */
    private function query(array $filters): Builder
    {
        return BillPayment::query()
            ->with(['ledgerTransaction.wallet.user:id,name,phone', 'ledgerTransaction.resolvedBy:id,username'])
            ->whereHas('ledgerTransaction', function (Builder $query): void {
                $query->whereIn('type', LedgerTransactionType::internetBillValues());
            })
            ->when(
                in_array($filters['status'], array_column(BillPaymentStatus::cases(), 'value'), true),
                fn(Builder $query) => $query->where('status', $filters['status']),
            )
            ->when(
                $filters['service_type'] !== '',
                fn(Builder $query) => $query->whereIn(
                    'service_type',
                    $filters['service_type'] === 'CG' ? ['CG', 'CG Router'] : [$filters['service_type']],
                ),
            )
            ->when(
                $filters['product_id'] !== '',
                fn(Builder $query) => $query->where('product_id', $filters['product_id']),
            )
            ->when($filters['payment_id'] > 0, fn(Builder $query) => $query->whereKey($filters['payment_id']))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $query->where(function (Builder $query) use ($filters): void {
                    $search = $filters['search'];
                    $query
                        ->whereLike('broadband_account_number', '%' . $search . '%')
                        ->orWhereLike('order_no', '%' . $search . '%')
                        ->orWhereLike('product_id', '%' . $search . '%')
                        ->orWhereHas('ledgerTransaction', function (Builder $transaction) use ($search): void {
                            $transaction
                                ->whereLike('transaction_no', '%' . $search . '%')
                                ->orWhereHas('wallet.user', function (Builder $user) use ($search): void {
                                    $user
                                        ->whereLike('name', '%' . $search . '%')
                                        ->orWhereLike('phone', '%' . $search . '%');
                                });
                        });
                });
            })
            ->when(
                $filters['from'] !== '',
                fn(Builder $query) => $query->whereDate('created_at', '>=', $filters['from']),
            )
            ->when($filters['to'] !== '', fn(Builder $query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->latest('created_at');
    }
}
