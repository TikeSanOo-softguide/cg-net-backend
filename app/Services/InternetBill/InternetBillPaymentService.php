<?php

namespace App\Services\InternetBill;

use App\Exceptions\InternetBillPaymentReviewConflict;
use App\Enums\BillPaymentNotificationEvent;
use App\Enums\BillPaymentStatus;
use App\Enums\LedgerAccountCode;
use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Enums\MessageCode;
use App\Enums\TransactionIdPrefix;
use App\Enums\WalletActorType;
use App\Enums\WalletStatus;
use App\Jobs\ReconcileStuckInternetBillPaymentsJob;
use App\Models\AdminNotification;
use App\Models\BillPayment;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\InternetBillPaymentStatusNotification;
use App\Services\AdminNotification\AdminNotificationDelivery;
use App\Services\Billing\BillingServerClient;
use App\Services\BroarbandAccount\AccountInfoService;
use App\Services\BroarbandAccount\BroadbandAccountService;
use App\Services\CgApiTokenException;
use App\Services\CgNetApiClient;
use App\Services\Ledger\LedgerPoster;
use App\Services\Package\CgNetProductCatalog;
use App\Services\Order\OrderNumberGenerator;
use App\Support\ApiMessage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class InternetBillPaymentService
{
    private const RECHARGE_REJECTED_MESSAGE = 'Chen Guang rejected the recharge request.';
    private const RECHARGE_UNKNOWN_MESSAGE = 'Chen Guang did not confirm the recharge.';
    private const RECONCILIATION_DETAILS_INCOMPLETE_MESSAGE = 'Stored recharge details are incomplete and cannot be reconciled.';
    private const RECONCILIATION_DETAILS_CHANGED_MESSAGE = 'Account recharge details changed or are unavailable during reconciliation.';
    private const RECONCILIATION_STATUS_UNAVAILABLE_MESSAGE = 'Payment status could not be checked during reconciliation.';
    private const PAYMENT_TIMEOUT_MESSAGE = 'Payment timed out waiting for billing confirmation.';
    private const RECHARGE_NO_RESPONSE_MESSAGE = 'Chen Guang recharge request did not receive a response.';
    private const RECHARGE_INVALID_RESPONSE_MESSAGE = 'Chen Guang returned an invalid recharge response.';

    public function __construct(
        protected CgNetApiClient $cgNet,
        protected AccountInfoService $accountInfo,
        protected BillingServerClient $billing,
        protected LedgerPoster $ledger,
        protected OrderNumberGenerator $orderNumbers,
        protected BroadbandAccountService $broadbandAccounts,
        protected AdminNotificationDelivery $adminNotificationDelivery,
        protected CgNetProductCatalog $catalog,
    ) {}

    /**
     * @return array{
     *     http_status: int,
     *     body: array<string, mixed>
     * }
     */
    public function pay(
        User $user,
        string $accountNumber,
        string $serviceType,
        string $idempotencyKey,
        ?string $remark = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?string $productId = null,
    ): array {
        $wallet = $user->wallet;

        if (!$wallet) {
            return $this->coded(404, MessageCode::FtthWalletNotFound);
        }

        if ($wallet->status !== WalletStatus::Active) {
            return $this->coded(403, MessageCode::FtthWalletInactive);
        }

        $accountNumber = trim($accountNumber);

        if ($accountNumber === '') {
            return $this->accountMissing();
        }

        $existing = LedgerTransaction::query()->with('billPayment')->where('idempotency_key', $idempotencyKey)->first();

        if ($existing) {
            if ((int) $existing->wallet_id !== (int) $wallet->id || !$existing->type?->isInternetBill()) {
                return $this->coded(409, MessageCode::FtthCannotReplay);
            }

            return $this->existingResponse($existing, $accountNumber, $serviceType);
        }

        try {
            $accountInfo = $this->accountInfo->find($serviceType, $accountNumber);
        } catch (ConnectionException | RuntimeException) {
            return $this->coded(502, MessageCode::FtthBillingFailed);
        }

        if ($accountInfo === null) {
            return $this->accountMissing();
        }

        $resolved = $this->payableProduct($serviceType, $accountInfo, $productId);

        if (isset($resolved['error'])) {
            return $resolved['error'];
        }

        $product = $resolved['product'];
        $snapshot = $resolved['snapshot'];
        $productId = $product['product_id'];
        $amount = $product['product_price'];

        if ($wallet->balance < $amount) {
            return $this->coded(422, MessageCode::FtthInsufficientBalance, [
                'errors' => [
                    'amount' => [MessageCode::FtthInsufficientBalance->message()],
                ],
            ]);
        }

        try {
            $debitResult = $this->debitWallet(
                wallet: $wallet,
                user: $user,
                amount: $amount,
                serviceType: $serviceType,
                productId: $productId,
                productPrice: $amount,
                snapshot: $snapshot,
                remark: $remark,
                idempotencyKey: $idempotencyKey,
                accountNumber: $accountNumber,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            );

            if (!$debitResult['created']) {
                return $this->existingResponse($debitResult['transaction'], $accountNumber, $serviceType);
            }

            $pendingTransaction = $debitResult['transaction'];
        } catch (UniqueConstraintViolationException) {
            $existing = LedgerTransaction::query()
                ->with('billPayment')
                ->where('idempotency_key', $idempotencyKey)
                ->firstOrFail();

            if ((int) $existing->wallet_id !== (int) $wallet->id || !$existing->type?->isInternetBill()) {
                return $this->coded(409, MessageCode::FtthCannotReplay);
            }

            return $this->existingResponse($existing, $accountNumber, $serviceType);
        } catch (ValidationException $exception) {
            throw $exception;
        }

        $billPayment = $pendingTransaction->billPayment;
        if (!$billPayment) {
            throw new RuntimeException('Internet payment details were not saved with the ledger debit.');
        }

        // // TEMP: force processing so the app can be tested. Remove after the test.
        // return $this->leaveProcessing($pendingTransaction, $accountNumber, [
        //     'outcome' => 'unknown',
        //     'message' => 'The provider did not confirm the payment.',
        // ]);

        $billingResponse = $this->submitRecharge($billPayment);

        return match ($billingResponse['outcome']) {
            'success' => $this->completePayment($pendingTransaction, $accountNumber, $billingResponse),
            'rejected' => $this->failAndRefund($pendingTransaction, $wallet, $user, $accountNumber, $billingResponse),
            default => $this->leaveProcessing($pendingTransaction, $accountNumber, $billingResponse),
        };
    }

    /**
     * @return array{http_status: int, body: array<string, mixed>}
     */
    public function pendingSlip(User $user): array
    {
        $accountNumber = $user->broadband_account_number;

        if (!$accountNumber) {
            return $this->coded(422, MessageCode::FtthAccountMissing);
        }

        try {
            $slip = $this->billing->lookupPendingBillSlip($accountNumber);
        } catch (ConnectionException | RuntimeException $exception) {
            return $this->coded(502, MessageCode::FtthBillingFailed, [
                'message' => $exception->getMessage(),
            ]);
        }

        $billMonth = $slip['bill_month'];
        $billMonthLabel = Carbon::createFromFormat('!Y-m', $billMonth)->format('F Y');
        unset($slip['bill_month'], $slip['bill_month_label'], $slip['paid_slips']);

        $broadbandAccount = $this->broadbandAccounts->findByAccountNumber($accountNumber);

        return $this->coded(200, MessageCode::FtthPendingSlip, [
            'data' => [
                'bill_month' => $billMonth,
                'bill_month_label' => $billMonthLabel,
                'customer_name' => $broadbandAccount['customer_name'] ?? null,
                'payment_method' => 'CTO',
                'slip' => $slip,
            ],
        ]);
    }

    /**
     * @return array{http_status: int, body: array<string, mixed>}
     */
    public function paidSlips(User $user): array
    {
        $accountNumber = $user->broadband_account_number;

        if (!$accountNumber) {
            return $this->coded(422, MessageCode::FtthAccountMissing);
        }

        try {
            $paidSlips = $this->billing->lookupPaidBillSlips($accountNumber);
            $broadbandAccount = $this->broadbandAccounts->findByAccountNumber($accountNumber);
            $customerName = $broadbandAccount['customer_name'] ?? null;
            $paidSlips = array_map(
                fn(array $paidSlip): array => $this->formatPaidSlip($paidSlip, $accountNumber, $customerName),
                $paidSlips,
            );
            usort(
                $paidSlips,
                fn(array $first, array $second): int => strcmp($second['bill_month'], $first['bill_month']),
            );
        } catch (RuntimeException $exception) {
            return $this->coded(502, MessageCode::FtthBillingFailed, [
                'message' => $exception->getMessage(),
            ]);
        }

        return $this->coded(200, MessageCode::FtthPaidSlips, [
            'data' => [
                'paid_slips' => $paidSlips,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $paidSlip
     * @return array<string, mixed>
     */
    protected function formatPaidSlip(array $paidSlip, string $accountNumber, ?string $customerName): array
    {
        $paidSlipData = is_array($paidSlip['data'] ?? null) ? $paidSlip['data'] : [];
        $billMonth = $paidSlip['bill_month'] ?? ($paidSlipData['bill_month'] ?? null);

        if (!is_string($billMonth) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $billMonth) !== 1) {
            throw new RuntimeException('The billing server returned a paid slip without a valid bill month.');
        }

        $slip = $paidSlip['slip'] ?? ($paidSlipData['slip'] ?? null);
        if (!is_array($slip)) {
            $slip = array_intersect_key(
                [...$paidSlip, ...$paidSlipData],
                array_flip(['account_number', 'amount', 'slip_url', 'url']),
            );
        }

        $slip['account_number'] ??= $accountNumber;

        return [
            'bill_month' => $billMonth,
            'bill_month_label' => Carbon::createFromFormat('!Y-m', $billMonth)->format('F Y'),
            'customer_name' => $customerName,
            'payment_method' => 'CTO',
            'slip' => $slip,
        ];
    }

    /**
     * Re-check the account and retry RechargeAPI with the persisted OrderNo.
     */
    public function reconcile(LedgerTransaction $transaction): void
    {
        if (!$transaction->type?->isInternetBill()) {
            return;
        }

        $transaction->refresh()->loadMissing(['billPayment', 'wallet.user']);

        if ($transaction->status !== LedgerTransactionStatus::Processing) {
            return;
        }

        $graceSeconds = (int) config('services.cg_api.processing_grace_seconds', 60);
        $maxAgeSeconds = (int) config('services.cg_api.processing_max_age_seconds', 900);

        if ($transaction->created_at?->gt(now()->subSeconds($graceSeconds))) {
            return;
        }

        $accountNumber =
            (string) ($transaction->billPayment?->broadband_account_number ??
                ($transaction->billPayment?->external_response['broadband_account_number'] ??
                    ($transaction->wallet?->user?->broadband_account_number ?? '')));

        $payment = $transaction->billPayment;
        try {
            if (
                $payment === null ||
                $payment->order_no === null ||
                $payment->service_type === null ||
                $payment->product_id === null ||
                $payment->product_price === null
            ) {
                $status = [
                    'outcome' => 'unknown',
                    'message' => self::RECONCILIATION_DETAILS_INCOMPLETE_MESSAGE,
                ];
            } else {
                $accountInfo = $this->accountInfo->find($payment->service_type, $accountNumber);
                $currentProductId = $accountInfo['productID'] ?? null;
                $currentProductPrice = $accountInfo['productPrice'] ?? null;
                $currentProduct = $this->normalizeProductDetails($currentProductId, $currentProductPrice);

                if (
                    $accountInfo === null ||
                    $currentProduct === null ||
                    !$this->rechargeDetailsStillValid($accountInfo, $payment, $currentProduct)
                ) {
                    $status = [
                        'outcome' => 'unknown',
                        'message' => self::RECONCILIATION_DETAILS_CHANGED_MESSAGE,
                    ];
                } else {
                    $status = $this->submitRecharge($payment, isRetry: true);
                }
            }
        } catch (ConnectionException | RuntimeException $exception) {
            $status = [
                'outcome' => 'unknown',
                'message' => self::RECONCILIATION_STATUS_UNAVAILABLE_MESSAGE,
                'exception' => $exception->getMessage(),
            ];
        }

        if ($status['outcome'] === 'success') {
            $this->markPaymentSuccessful($transaction, $accountNumber, $status);
            $this->refreshCompletedAccountSnapshot($transaction, $accountNumber);

            return;
        }

        if ($status['outcome'] === 'rejected') {
            $wallet = Wallet::query()->find($transaction->wallet_id);
            $user = $wallet?->user;

            if (!$wallet || !$user) {
                Log::error('Unable to refund rejected Internet bill payment during reconciliation.', [
                    'ledger_transaction_id' => $transaction->id,
                    'transaction_no' => $transaction->transaction_no,
                    'wallet_id' => $transaction->wallet_id,
                    'wallet_exists' => $wallet !== null,
                    'user_exists' => $user !== null,
                    'account_number' => $accountNumber,
                    'billing_response' => $status,
                ]);

                $this->markPaymentForReview($transaction, $accountNumber, [
                    ...$status,
                    'message' => 'The payment was rejected, but its wallet owner could not be resolved for refund.',
                    'manual_review_reason' => 'refund_owner_unavailable',
                ]);

                return;
            }

            $this->refundWalletBalance($transaction, $wallet, $user, $accountNumber, $status);

            return;
        }

        if ($transaction->created_at?->lte(now()->subSeconds($maxAgeSeconds))) {
            $this->markPaymentForReview($transaction, $accountNumber, $status);

            return;
        }

        $retrySeconds = (int) config('services.cg_api.processing_retry_seconds', 60);

        ReconcileStuckInternetBillPaymentsJob::dispatch($transaction->id)->delay(
            now()->addSeconds(max(1, $retrySeconds)),
        );
    }

    public function handleReconciliationFailure(LedgerTransaction $transaction, Throwable $exception): void
    {
        Log::error('Failed to reconcile Internet bill payment.', [
            'ledger_transaction_id' => $transaction->id,
            'transaction_no' => $transaction->transaction_no,
            'exception' => $exception->getMessage(),
        ]);

        $transaction->refresh()->loadMissing(['billPayment', 'wallet.user']);

        if ($transaction->status !== LedgerTransactionStatus::Processing) {
            return;
        }

        $accountNumber =
            (string) ($transaction->billPayment?->broadband_account_number ??
                ($transaction->billPayment?->external_response['broadband_account_number'] ??
                    ($transaction->wallet?->user?->broadband_account_number ?? '')));
        $status = [
            'outcome' => 'unknown',
            'message' => self::RECONCILIATION_STATUS_UNAVAILABLE_MESSAGE,
            'exception' => $exception->getMessage(),
            'manual_review_reason' => 'reconciliation_failed',
        ];

        $this->markPaymentForReview($transaction, $accountNumber, $status);
    }

    /**
     * @param  array<string, mixed>  $accountInfo
     * @return array{
     *     product: array{product_id: string, product_price: float},
     *     snapshot: array<string, mixed>
     * }|array{error: array{http_status: int, body: array<string, mixed>}}
     */
    protected function payableProduct(string $serviceType, array $accountInfo, ?string $requestedProductId): array
    {
        $current = $this->normalizeProductDetails(
            $accountInfo['productID'] ?? null,
            $accountInfo['productPrice'] ?? null,
        );

        if ($current === null) {
            return ['error' => $this->coded(502, MessageCode::FtthBillingFailed)];
        }

        $requested = trim((string) $requestedProductId);

        if ($requested === '' || $requested === $current['product_id']) {
            return [
                'product' => $current,
                'snapshot' => $this->productSnapshot($accountInfo, $accountInfo),
            ];
        }

        $line = trim((string) ($accountInfo['productLine'] ?? ($accountInfo['product_line'] ?? '')));
        $speed = trim((string) ($accountInfo['productSpeed'] ?? ''));

        try {
            $catalogProduct = $this->catalog->findForServiceType($serviceType, $requested);
        } catch (RuntimeException) {
            return ['error' => $this->coded(502, MessageCode::FtthBillingFailed)];
        }

        if (
            $catalogProduct === null ||
            $line === '' ||
            $speed === '' ||
            !$this->catalog->isMatchingBillTerm($catalogProduct, $line, $speed)
        ) {
            return [
                'error' => $this->coded(422, MessageCode::FtthProductUnavailable, [
                    'errors' => [
                        'product_id' => [MessageCode::FtthProductUnavailable->message()],
                    ],
                ]),
            ];
        }

        $product = $this->normalizeProductDetails($catalogProduct['productID'], $catalogProduct['productPrice']);

        if ($product === null) {
            return ['error' => $this->coded(502, MessageCode::FtthBillingFailed)];
        }

        return [
            'product' => $product,
            'snapshot' => $this->productSnapshot($catalogProduct, $accountInfo),
        ];
    }

    /**
     * @param  array<string, mixed>  $accountInfo
     * @param  array{product_id: string, product_price: float}  $currentProduct
     */
    protected function rechargeDetailsStillValid(array $accountInfo, BillPayment $payment, array $currentProduct): bool
    {
        if (
            $currentProduct['product_id'] === $payment->product_id &&
            $currentProduct['product_price'] === (float) $payment->product_price
        ) {
            return true;
        }

        $snapshot = is_array($payment->snapshot) ? $payment->snapshot : [];
        $accountLine = trim((string) ($accountInfo['productLine'] ?? ($accountInfo['product_line'] ?? '')));
        $accountSpeed = trim((string) ($accountInfo['productSpeed'] ?? ''));
        $paidLine = trim((string) ($snapshot['product_line'] ?? ''));
        $paidSpeed = trim((string) ($snapshot['product_speed'] ?? ''));

        return $accountLine !== '' &&
            $accountSpeed !== '' &&
            $accountLine === $paidLine &&
            $accountSpeed === $paidSpeed;
    }

    /**
     * @return array{product_id: string, product_price: float}|null
     */
    protected function normalizeProductDetails(mixed $productId, mixed $productPrice): ?array
    {
        if (
            (!is_string($productId) && !is_int($productId)) ||
            trim((string) $productId) === '' ||
            !is_numeric($productPrice) ||
            (float) $productPrice < 1 ||
            round((float) $productPrice, 2) !== (float) $productPrice
        ) {
            return null;
        }

        return [
            'product_id' => (string) $productId,
            'product_price' => round((float) $productPrice, 2),
        ];
    }

    protected function debitWallet(
        Wallet $wallet,
        User $user,
        float $amount,
        string $serviceType,
        string $productId,
        float $productPrice,
        array $snapshot,
        ?string $remark,
        string $idempotencyKey,
        string $accountNumber,
        ?string $ipAddress,
        ?string $userAgent,
    ): array {
        return DB::transaction(function () use (
            $wallet,
            $user,
            $amount,
            $serviceType,
            $productId,
            $productPrice,
            $snapshot,
            $remark,
            $idempotencyKey,
            $accountNumber,
            $ipAddress,
            $userAgent,
        ) {
            /** @var Wallet $lockedWallet */
            $lockedWallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $processing = LedgerTransaction::query()
                ->with('billPayment')
                ->where('wallet_id', $lockedWallet->id)
                ->whereIn('type', LedgerTransactionType::internetBillValues())
                ->whereIn('status', [LedgerTransactionStatus::Processing, LedgerTransactionStatus::Review])
                ->whereHas('billPayment', function ($query) use ($accountNumber, $serviceType): void {
                    $query
                        ->where('broadband_account_number', $accountNumber)
                        ->where('service_type', $serviceType)
                        ->whereIn('status', [BillPaymentStatus::Processing, BillPaymentStatus::Review]);
                })
                ->first();

            if ($processing) {
                return [
                    'transaction' => $processing,
                    'created' => false,
                ];
            }

            $transaction = $this->ledger->debitWallet(
                wallet: $lockedWallet,
                amount: $amount,
                contraAccount: LedgerAccountCode::InternetServiceRevenue,
                type: LedgerTransactionType::forInternetServiceType($serviceType),
                status: LedgerTransactionStatus::Processing,
                idempotencyKey: $idempotencyKey,
                actorType: WalletActorType::User,
                actorId: $user->id,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                note: 'Internet bill ' . $accountNumber,
                transactionIdPrefix: TransactionIdPrefix::forPayBill($serviceType),
            );

            BillPayment::query()->create([
                'ledger_transaction_id' => $transaction->id,
                'broadband_account_number' => $accountNumber,
                'order_no' => $this->orderNumbers->generate(),
                'service_type' => $serviceType,
                'product_id' => $productId,
                'product_price' => $productPrice,
                'snapshot' => $snapshot,
                'remark' => $remark,
                'status' => BillPaymentStatus::Processing,
                'external_response' => [
                    'broadband_account_number' => $accountNumber,
                    'phase' => 'debited',
                ],
            ]);

            return [
                'transaction' => $transaction->refresh()->load('billPayment'),
                'created' => true,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $billingResponse
     * @return array{http_status: int, body: array<string, mixed>}
     */
    protected function completePayment(
        LedgerTransaction $transaction,
        string $accountNumber,
        array $billingResponse,
    ): array {
        $completion = $this->markPaymentSuccessful($transaction, $accountNumber, $billingResponse);
        $completedTransaction = $completion['transaction'];

        if ($completedTransaction->status !== LedgerTransactionStatus::Completed) {
            return $this->existingResponse(
                $completedTransaction->load('billPayment'),
                $accountNumber,
                $completedTransaction->billPayment?->service_type,
            );
        }

        $this->refreshCompletedAccountSnapshot($completedTransaction, $accountNumber);

        return $this->coded(200, MessageCode::FtthPaid, [
            'data' => $this->paymentResponseData(
                $completedTransaction,
                $accountNumber,
                LedgerTransactionStatus::Completed->value,
            ),
        ]);
    }

    /**
     * @param  array<string, mixed>  $billingResponse
     * @return array{http_status: int, body: array<string, mixed>}
     */
    protected function failAndRefund(
        LedgerTransaction $transaction,
        Wallet $wallet,
        User $user,
        string $accountNumber,
        array $billingResponse,
    ): array {
        $refundTransaction = $this->refundWalletBalance($transaction, $wallet, $user, $accountNumber, $billingResponse);

        $data = $this->paymentResponseData($transaction, $accountNumber, LedgerTransactionStatus::Failed->value);
        $data['refund_transaction_no'] = $refundTransaction->transaction_no;

        return $this->coded(502, MessageCode::FtthRefunded, [
            'data' => $data,
        ]);
    }

    /**
     * @param  array<string, mixed>  $billingResponse
     * @return array{http_status: int, body: array<string, mixed>}
     */
    protected function leaveProcessing(
        LedgerTransaction $transaction,
        string $accountNumber,
        array $billingResponse,
    ): array {
        $billPayment = BillPayment::query()->updateOrCreate(
            ['ledger_transaction_id' => $transaction->id],
            [
                'broadband_account_number' => $accountNumber,
                'status' => BillPaymentStatus::Processing,
                ...$this->paymentResponseAttributes($billingResponse, $accountNumber, 'awaiting_billing_confirmation'),
            ],
        );

        $delaySeconds = (int) config('services.cg_api.processing_grace_seconds', 60);

        ReconcileStuckInternetBillPaymentsJob::dispatch($transaction->id)->delay(
            now()->addSeconds(max(1, $delaySeconds)),
        );

        $this->notifyUser(
            $transaction->wallet?->user,
            BillPaymentNotificationEvent::Processing,
            $billPayment,
            $transaction,
            $accountNumber,
        );

        return $this->coded(202, MessageCode::FtthProcessing, [
            'success' => true,
            'data' => $this->paymentResponseData(
                $transaction,
                $accountNumber,
                LedgerTransactionStatus::Processing->value,
            ),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function submitRecharge(BillPayment $payment, bool $isRetry = false): array
    {
        $payload = [
            'OrderNo' => (string) $payment->order_no,
            'Account' => (string) $payment->broadband_account_number,
            'ServiceType' => (string) $payment->service_type,
            'ProductID' => (string) $payment->product_id,
            'ProductPrice' => (float) $payment->product_price,
            'Remark' => $payment->remark ?? '',
        ];

        try {
            $response = $this->cgNet->post('RechargeAPI', $payload);
        } catch (ConnectionException | CgApiTokenException $exception) {
            return [
                'outcome' => 'unknown',
                'message' => self::RECHARGE_NO_RESPONSE_MESSAGE,
                'exception' => $exception->getMessage(),
            ];
        } catch (Throwable $exception) {
            Log::error('Unexpected Internet recharge submission failure.', [
                'bill_payment_id' => $payment->id,
                'ledger_transaction_id' => $payment->ledger_transaction_id,
                'order_no' => $payment->order_no,
                'exception' => $exception,
            ]);

            return [
                'outcome' => 'unknown',
                'message' => self::RECHARGE_UNKNOWN_MESSAGE,
                'exception' => $exception->getMessage(),
            ];
        }

        $payload = $response->json();
        if ($response->serverError() || in_array($response->status(), [408, 429], true)) {
            return [
                'outcome' => 'unknown',
                'message' => $this->providerMessage($payload, self::RECHARGE_UNKNOWN_MESSAGE),
                'http_status' => $response->status(),
                'payload' => $payload,
            ];
        }

        if (!$response->successful()) {
            return [
                'outcome' => 'rejected',
                'message' => $this->providerMessage($payload, self::RECHARGE_REJECTED_MESSAGE),
                'http_status' => $response->status(),
                'payload' => $payload,
            ];
        }

        if (!is_array($payload) || !is_numeric($payload['ErrCode'] ?? null)) {
            return [
                'outcome' => 'unknown',
                'message' => self::RECHARGE_INVALID_RESPONSE_MESSAGE,
                'http_status' => $response->status(),
                'payload' => $payload,
            ];
        }

        $result = match ((int) $payload['ErrCode']) {
            0 => [
                'outcome' => 'success',
                'payload' => $payload,
            ],
            1 => $isRetry
                ? [
                    'outcome' => 'success',
                    'payload' => $payload,
                ]
                : [
                    'outcome' => 'rejected',
                    'message' => $this->providerMessage($payload, self::RECHARGE_REJECTED_MESSAGE),
                    'http_status' => $response->status(),
                    'payload' => $payload,
                ],
            2, 100, 500 => [
                'outcome' => 'rejected',
                'message' => $this->providerMessage($payload, self::RECHARGE_REJECTED_MESSAGE),
                'http_status' => $response->status(),
                'payload' => $payload,
            ],
            default => [
                'outcome' => 'unknown',
                'message' => $this->providerMessage($payload, self::RECHARGE_UNKNOWN_MESSAGE),
                'http_status' => $response->status(),
                'payload' => $payload,
            ],
        };

        $result['attempt'] = $isRetry ? 'reconciliation_retry' : 'initial';

        return $result;
    }

    protected function providerMessage(mixed $payload, string $fallback): string
    {
        return is_array($payload) && is_string($payload['Message'] ?? null) ? $payload['Message'] : $fallback;
    }

    /**
     * @return array<string, mixed>
     */
    protected function paymentResponseData(
        LedgerTransaction $transaction,
        ?string $accountNumber = null,
        ?string $statusOverride = null,
    ): array {
        $billPayment = $transaction->billPayment()->first();
        $snapshot = is_array($billPayment?->snapshot) ? $billPayment->snapshot : [];
        $status = $statusOverride ?? ($billPayment?->status?->value ?? $transaction->status->value);

        return [
            'transaction_no' => $transaction->transaction_no,
            'order_no' => $billPayment?->order_no,
            'account' => $accountNumber ?? $billPayment?->broadband_account_number,
            'service_type' => $billPayment?->service_type,
            'amount' => $transaction->amount,
            'customer_name' => $snapshot['customer_name'] ?? null,
            'end_time' => $snapshot['end_time'] ?? null,
            'package' => [
                'product_id' => $billPayment?->product_id ?? ($snapshot['product_id'] ?? null),
                'product_name' => $snapshot['product_name'] ?? null,
                'product_price' => $billPayment?->product_price ?? ($snapshot['product_price'] ?? null),
                'product_line' => $snapshot['product_line'] ?? null,
                'product_speed' => $snapshot['product_speed'] ?? null,
                'month_cycle' => $snapshot['month_cycle'] ?? null,
                'month_cycle_unit' => $snapshot['month_cycle_unit'] ?? null,
            ],
            'remark' => $billPayment?->remark,
            'status' => $status,
            'created_at' =>
                $billPayment?->created_at?->format('Y-m-d H:i:s') ?? $transaction->created_at?->format('Y-m-d H:i:s'),
            'confirmed_at' => $billPayment?->confirmed_at?->format('Y-m-d H:i:s'),
            'billing_status' => $status,
        ];
    }

    /**
     * Move an unresolved external payment to manual review without refunding it.
     *
     * @param  array<string, mixed>  $billingResponse
     */
    protected function markPaymentForReview(
        LedgerTransaction $transaction,
        string $accountNumber,
        array $billingResponse,
    ): void {
        $paymentId = DB::transaction(function () use ($transaction, $accountNumber, $billingResponse): ?int {
            /** @var LedgerTransaction $locked */
            $locked = LedgerTransaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== LedgerTransactionStatus::Processing) {
                return null;
            }

            $billPayment = $locked->billPayment()->first();
            $externalResponse = is_array($billPayment?->external_response) ? $billPayment->external_response : [];

            if (($externalResponse['phase'] ?? null) === 'manual_review') {
                return null;
            }

            $reviewResponse = [
                ...$billingResponse,
                'broadband_account_number' => $accountNumber,
                'phase' => 'manual_review',
                'message' => $billingResponse['message'] ?? self::PAYMENT_TIMEOUT_MESSAGE,
            ];

            $locked->update(['status' => LedgerTransactionStatus::Review]);

            $billPayment = BillPayment::query()->updateOrCreate(
                ['ledger_transaction_id' => $locked->id],
                [
                    'broadband_account_number' => $accountNumber,
                    'status' => BillPaymentStatus::Review,
                    'external_response' => $reviewResponse,
                ],
            );

            return $billPayment->id;
        });

        if ($paymentId === null) {
            return;
        }

        $notification = AdminNotification::query()->create([
            'type' => 'other',
            'title' => 'Internet payment requires manual review',
            'body' => sprintf(
                'Internet payment %s for account %s could not be confirmed automatically.',
                $transaction->transaction_no,
                $accountNumber,
            ),
            'severity' => 'high',
            'reference_type' => 'bill_payment',
            'reference_id' => $paymentId,
            'sent_at' => now(),
        ]);

        $this->adminNotificationDelivery->deliver($notification, 'billing.view');
    }

    /**
     * @param  array<string, mixed>  $billingResponse
     * @return array{transaction: LedgerTransaction, completed: bool}
     */
    public function markPaymentSuccessful(
        LedgerTransaction $transaction,
        string $accountNumber,
        array $billingResponse,
    ): array {
        $completedTransaction = DB::transaction(function () use ($transaction, $accountNumber, $billingResponse) {
            /** @var LedgerTransaction $locked */
            $locked = LedgerTransaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== LedgerTransactionStatus::Processing) {
                return [
                    'transaction' => $locked,
                    'completed' => false,
                ];
            }

            $locked->update([
                'status' => LedgerTransactionStatus::Completed,
                'posted_at' => $locked->posted_at ?? now(),
            ]);

            $billPayment = BillPayment::query()->updateOrCreate(
                ['ledger_transaction_id' => $locked->id],
                [
                    'broadband_account_number' => $accountNumber,
                    'status' => BillPaymentStatus::Completed,
                    ...$this->paymentResponseAttributes($billingResponse, $accountNumber),
                    'confirmed_at' => now(),
                ],
            );

            return [
                'transaction' => $locked->refresh(),
                'bill_payment' => $billPayment,
                'completed' => true,
            ];
        });

        if ($completedTransaction['completed']) {
            $this->notifyUser(
                $transaction->wallet?->user,
                BillPaymentNotificationEvent::Completed,
                $completedTransaction['bill_payment'],
                $transaction,
                $accountNumber,
            );
        }

        return $completedTransaction;
    }

    public function resolveReviewSuccessfully(LedgerTransaction $transaction, int $adminId, ?string $note = null): void
    {
        $billPayment = DB::transaction(function () use ($transaction, $adminId, $note): BillPayment {
            /** @var LedgerTransaction $locked */
            $locked = LedgerTransaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if (!$locked->type->isInternetBill() || $locked->status !== LedgerTransactionStatus::Review) {
                throw new InternetBillPaymentReviewConflict('The Internet payment is no longer awaiting review.');
            }

            $billPayment = $locked->billPayment()->first();
            if ($billPayment === null) {
                throw new RuntimeException('The Internet bill payment record is missing.');
            }

            $externalResponse = is_array($billPayment->external_response) ? $billPayment->external_response : [];
            $externalResponse['phase'] = 'manual_review_completed';

            $locked->update([
                'status' => LedgerTransactionStatus::Completed,
                'posted_at' => $locked->posted_at ?? now(),
                'note' => $note,
                'resolved_by' => $adminId,
                'resolved_at' => now(),
            ]);
            $billPayment->update([
                'status' => BillPaymentStatus::Completed,
                'external_response' => $externalResponse,
                'confirmed_at' => now(),
            ]);

            return $billPayment;
        });

        $accountNumber = (string) $billPayment->broadband_account_number;
        $this->notifyUser(
            $transaction->wallet?->user,
            BillPaymentNotificationEvent::Completed,
            $billPayment,
            $transaction,
            $accountNumber,
        );
    }

    public function refundReviewPayment(
        LedgerTransaction $transaction,
        User $user,
        int $adminId,
        ?string $note = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): LedgerTransaction {
        $transaction->loadMissing(['billPayment', 'wallet.user']);

        if (
            !$transaction->type->isInternetBill() ||
            $transaction->status !== LedgerTransactionStatus::Review ||
            $transaction->billPayment === null
        ) {
            throw new InternetBillPaymentReviewConflict('The Internet payment is no longer awaiting review.');
        }

        $accountNumber = (string) $transaction->billPayment->broadband_account_number;
        $billingResponse = is_array($transaction->billPayment->external_response)
            ? $transaction->billPayment->external_response
            : [];
        $billingResponse['phase'] = 'manual_review_refunded';

        return $this->refundWalletBalance(
            $transaction,
            $transaction->wallet,
            $user,
            $accountNumber,
            $billingResponse,
            requireManualReview: true,
            note: $note,
            resolvedBy: $adminId,
            resolvedAt: now(),
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }

    /** @return array{note: ?string, resolved_by: ?int, resolved_at: ?Carbon} */
    protected function resolutionAttributes(
        ?string $note,
        bool $requireManualReview,
        ?int $resolvedBy = null,
        ?Carbon $resolvedAt = null,
    ): array {
        return [
            'note' => $note,
            'resolved_by' => $requireManualReview ? $resolvedBy : null,
            'resolved_at' => $requireManualReview ? $resolvedAt ?? now() : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $billingResponse
     */
    public function refundWalletBalance(
        LedgerTransaction $debitTransaction,
        Wallet $wallet,
        User $user,
        string $accountNumber,
        array $billingResponse,
        bool $requireManualReview = false,
        ?string $note = null,
        ?int $resolvedBy = null,
        ?Carbon $resolvedAt = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): LedgerTransaction {
        $refunded = false;
        $billPayment = null;

        $refundTransaction = DB::transaction(function () use (
            $debitTransaction,
            $wallet,
            $user,
            $accountNumber,
            $billingResponse,
            $requireManualReview,
            $note,
            $resolvedBy,
            $resolvedAt,
            $ipAddress,
            $userAgent,
            &$refunded,
            &$billPayment,
        ) {
            /** @var LedgerTransaction $lockedDebit */
            $lockedDebit = LedgerTransaction::query()->whereKey($debitTransaction->id)->lockForUpdate()->firstOrFail();

            $existingRefund = LedgerTransaction::query()
                ->where('reversal_of', $lockedDebit->id)
                ->where('type', LedgerTransactionType::Refund)
                ->lockForUpdate()
                ->first();

            if ($existingRefund) {
                $attributes = $this->resolutionAttributes($note, $requireManualReview, $resolvedBy, $resolvedAt);
                $lockedDebit->update([
                    'status' => LedgerTransactionStatus::Failed,
                    ...$attributes,
                ]);
                BillPayment::query()->updateOrCreate(
                    ['ledger_transaction_id' => $lockedDebit->id],
                    [
                        'broadband_account_number' => $accountNumber,
                        'status' => BillPaymentStatus::Failed,
                        ...$this->paymentResponseAttributes($billingResponse, $accountNumber),
                        'confirmed_at' => now(),
                    ],
                );
                return $existingRefund;
            }

            if ($requireManualReview && $lockedDebit->status !== LedgerTransactionStatus::Review) {
                throw new InternetBillPaymentReviewConflict('The Internet payment is no longer awaiting review.');
            }

            if ($lockedDebit->status === LedgerTransactionStatus::Completed) {
                throw new RuntimeException('Cannot refund a completed Internet bill payment.');
            }

            if ($lockedDebit->status === LedgerTransactionStatus::Failed) {
                $existingRefund = LedgerTransaction::query()
                    ->where('reversal_of', $lockedDebit->id)
                    ->where('type', LedgerTransactionType::Refund)
                    ->firstOrFail();
                $attributes = $this->resolutionAttributes($note, $requireManualReview, $resolvedBy, $resolvedAt);
                $lockedDebit->update($attributes);
                return $existingRefund;
            }

            $amount = (float) $lockedDebit->amount;
            $refundActor = $requireManualReview
                ? [
                    'actor_type' => WalletActorType::Admin,
                    'actor_id' => $resolvedBy,
                ]
                : [
                    'actor_type' => WalletActorType::System,
                    'actor_id' => null,
                ];

            $refundTransaction = $this->ledger->creditWallet(
                wallet: $wallet,
                amount: $amount,
                contraAccount: LedgerAccountCode::InternetServiceRevenue,
                type: LedgerTransactionType::Refund,
                status: LedgerTransactionStatus::Completed,
                idempotencyKey: 'refund:' . $lockedDebit->idempotency_key,
                actorType: $refundActor['actor_type'],
                actorId: $refundActor['actor_id'],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                reversalOf: $lockedDebit->id,
            );

            $attributes = $this->resolutionAttributes($note, $requireManualReview, $resolvedBy, $resolvedAt);
            $lockedDebit->update([
                'status' => LedgerTransactionStatus::Failed,
                ...$attributes,
            ]);

            $billPayment = BillPayment::query()->updateOrCreate(
                ['ledger_transaction_id' => $lockedDebit->id],
                [
                    'broadband_account_number' => $accountNumber,
                    'status' => BillPaymentStatus::Failed,
                    ...$this->paymentResponseAttributes($billingResponse, $accountNumber),
                    'confirmed_at' => now(),
                ],
            );

            $refunded = true;

            return $refundTransaction->refresh();
        });

        if ($refunded) {
            if (!($billPayment instanceof BillPayment)) {
                throw new RuntimeException('The Internet bill payment record is missing.');
            }

            $this->notifyUser(
                $user,
                BillPaymentNotificationEvent::Refunded,
                $billPayment,
                $debitTransaction,
                $accountNumber,
                $refundTransaction->transaction_no,
            );
        }

        return $refundTransaction;
    }

    protected function notifyUser(
        ?User $user,
        BillPaymentNotificationEvent $event,
        BillPayment $billPayment,
        LedgerTransaction $transaction,
        string $accountNumber,
        ?string $refundTransactionNo = null,
    ): void {
        if ($user === null) {
            return;
        }

        $user->notify(
            new InternetBillPaymentStatusNotification(
                event: $event,
                billPaymentId: $billPayment->id,
                transactionNo: $transaction->transaction_no,
                amount: (float) $transaction->amount,
                accountNumber: $accountNumber,
                refundTransactionNo: $refundTransactionNo,
            ),
        );
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    protected function productSnapshot(array $product, array $accountInfo = []): array
    {
        return [
            'product_id' => $product['productID'] ?? null,
            'product_name' => $product['productName'] ?? null,
            'product_price' => $product['productPrice'] ?? null,
            'month_cycle' => $product['monthCycle'] ?? null,
            'month_cycle_unit' => $product['monthCycleUnit'] ?? null,
            'product_line' => $product['productLine'] ?? null,
            'product_speed' => $product['productSpeed'] ?? null,
            ...$this->accountSnapshotExtras($accountInfo),
        ];
    }

    /**
     * After a confirmed recharge, re-read AccountInfo for the new due date.
     * Payment success is never rolled back if this lookup fails.
     */
    protected function refreshCompletedAccountSnapshot(LedgerTransaction $transaction, string $accountNumber): void
    {
        $payment = $transaction->billPayment ?? $transaction->billPayment()->first();
        $serviceType = is_string($payment?->service_type) ? $payment->service_type : '';

        if ($payment === null || $serviceType === '' || $accountNumber === '') {
            return;
        }

        $snapshot = is_array($payment->snapshot) ? $payment->snapshot : [];
        $previousEndTime = $this->nullableText($snapshot['end_time_before'] ?? null);

        try {
            $account = $this->accountInfo->find($serviceType, $accountNumber);
        } catch (Throwable $exception) {
            Log::warning('AccountInfo lookup after bill payment success failed.', [
                'ledger_transaction_id' => $transaction->id,
                'account_number' => $accountNumber,
                'service_type' => $serviceType,
                'exception' => $exception->getMessage(),
            ]);
            $this->persistKnownDueDate($payment, $transaction, $snapshot, $previousEndTime);

            return;
        }

        if (!is_array($account)) {
            $this->persistKnownDueDate($payment, $transaction, $snapshot, $previousEndTime);

            return;
        }

        $name = $this->accountCustomerName($account);
        if ($name !== null) {
            $snapshot['customer_name'] = $name;
        }

        $updatedEndTime = $this->accountEndTime($account);
        $endTime = $updatedEndTime ?? $previousEndTime;
        if ($endTime !== null) {
            $snapshot['end_time'] = $endTime;
        }

        $payment->update(['snapshot' => $snapshot]);
        $transaction->setRelation('billPayment', $payment->fresh());
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    protected function persistKnownDueDate(
        BillPayment $payment,
        LedgerTransaction $transaction,
        array $snapshot,
        ?string $endTime,
    ): void {
        if ($endTime === null || trim((string) ($snapshot['end_time'] ?? '')) !== '') {
            return;
        }

        $snapshot['end_time'] = $endTime;
        $payment->update(['snapshot' => $snapshot]);
        $transaction->setRelation('billPayment', $payment->fresh());
    }

    /**
     * @param  array<string, mixed>  $account
     * @return array<string, mixed>
     */
    protected function accountSnapshotExtras(array $account): array
    {
        $extras = [];
        $name = $this->accountCustomerName($account);
        if ($name !== null) {
            $extras['customer_name'] = $name;
        }

        $endTime = $this->accountEndTime($account);
        if ($endTime !== null) {
            $extras['end_time_before'] = $endTime;
        }

        return $extras;
    }

    /**
     * @param  array<string, mixed>  $account
     */
    protected function accountCustomerName(array $account): ?string
    {
        return $this->firstAccountText($account, ['name', 'customer_name', 'account_name']);
    }

    /**
     * @param  array<string, mixed>  $account
     */
    protected function accountEndTime(array $account): ?string
    {
        return $this->firstAccountText($account, ['endtime', 'endTime', 'end_time']);
    }

    /**
     * @param  array<string, mixed>  $account
     * @param  list<string>  $keys
     */
    protected function firstAccountText(array $account, array $keys): ?string
    {
        foreach ($keys as $key) {
            $text = $this->nullableText($account[$key] ?? null);
            if ($text !== null) {
                return $text;
            }
        }

        return null;
    }

    protected function nullableText(mixed $value): ?string
    {
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $billingResponse
     * @return array{external_response: array<string, mixed>}
     */
    protected function paymentResponseAttributes(
        array $billingResponse,
        string $accountNumber,
        ?string $phase = null,
    ): array {
        $externalResponse = [...$billingResponse, 'broadband_account_number' => $accountNumber];

        if ($phase !== null) {
            $externalResponse['phase'] = $phase;
        }

        return [
            'external_response' => $externalResponse,
        ];
    }

    /**
     * @return array{http_status: int, body: array<string, mixed>}
     */
    protected function existingResponse(
        LedgerTransaction $existing,
        ?string $accountNumber = null,
        ?string $serviceType = null,
    ): array {
        if (
            ($accountNumber !== null && !$this->replayMatchesAccount($existing, $accountNumber)) ||
            ($serviceType !== null &&
                $existing->billPayment?->service_type !== null &&
                $existing->billPayment->service_type !== $serviceType)
        ) {
            return $this->coded(409, MessageCode::FtthCannotReplay);
        }

        $status = $existing->status;

        if ($existing->type?->isInternetBill() && $status === LedgerTransactionStatus::Completed) {
            return $this->coded(200, MessageCode::FtthAlreadyProcessed, [
                'success' => true,
                'data' => $this->paymentResponseData(
                    $existing,
                    $accountNumber,
                    LedgerTransactionStatus::Completed->value,
                ),
            ]);
        }

        if ($existing->type?->isInternetBill() && $status === LedgerTransactionStatus::Failed) {
            $refund = LedgerTransaction::query()
                ->where('reversal_of', $existing->id)
                ->where('type', LedgerTransactionType::Refund)
                ->first();

            $data = $this->paymentResponseData($existing, $accountNumber, LedgerTransactionStatus::Failed->value);
            $data['refund_transaction_no'] = $refund?->transaction_no;

            return $this->coded(502, MessageCode::FtthRefunded, [
                'data' => $data,
            ]);
        }

        if ($existing->type?->isInternetBill() && $status === LedgerTransactionStatus::Processing) {
            return $this->coded(202, MessageCode::FtthAlreadyProcessing, [
                'success' => true,
                'data' => $this->paymentResponseData(
                    $existing,
                    $accountNumber,
                    LedgerTransactionStatus::Processing->value,
                ),
            ]);
        }

        if ($existing->type?->isInternetBill() && $status === LedgerTransactionStatus::Review) {
            return $this->coded(202, MessageCode::FtthProcessing, [
                'success' => true,
                'data' => $this->paymentResponseData($existing, $accountNumber, LedgerTransactionStatus::Review->value),
            ]);
        }

        if ($existing->type === LedgerTransactionType::Refund) {
            return $this->coded(502, MessageCode::FtthRefunded, [
                'data' => [
                    'amount' => $existing->amount,
                    'billing_status' => LedgerTransactionStatus::Failed->value,
                    'transaction_no' => $existing->transaction_no,
                ],
            ]);
        }

        return $this->coded(409, MessageCode::FtthCannotReplay, [
            'data' => [
                'amount' => $existing->amount,
                'transaction_no' => $existing->transaction_no,
            ],
        ]);
    }

    protected function replayMatchesAccount(LedgerTransaction $existing, string $accountNumber): bool
    {
        $stored = $existing->billPayment?->broadband_account_number;

        if (!is_string($stored) || trim($stored) === '') {
            return true;
        }

        return trim($stored) === trim($accountNumber);
    }

    /**
     * @return array{http_status: int, body: array<string, mixed>}
     */
    protected function accountMissing(): array
    {
        return $this->coded(422, MessageCode::FtthAccountMissing, [
            'errors' => [
                'broadband_account_number' => [MessageCode::FtthAccountMissing->message()],
            ],
        ]);
    }

    protected function coded(int $httpStatus, MessageCode $code, array $body = []): array
    {
        $success = $body['success'] ?? $httpStatus >= 200 && $httpStatus < 300;

        return $this->response($httpStatus, ApiMessage::attach($code, array_merge(['success' => $success], $body)));
    }

    protected function response(int $httpStatus, array $body): array
    {
        return [
            'http_status' => $httpStatus,
            'body' => $body,
        ];
    }
}
