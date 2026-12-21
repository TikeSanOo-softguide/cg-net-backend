<?php

namespace App\Services\Customer;

use App\Enums\AccountDeletionStatus;
use App\Enums\MessageCode;
use App\Enums\UserLogEvent;
use App\Enums\UserStatus;
use App\Enums\WalletStatus;
use App\Exceptions\ApiMessageException;
use App\Jobs\ProcessAccountDeletionJob;
use App\Models\BillPayment;
use App\Models\ChangePasswordRequest;
use App\Models\ChangePlanRequest;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\CustomerPackage;
use App\Models\FailurePhoto;
use App\Models\FailureReport;
use App\Models\IdPhoto;
use App\Models\InstallationApplication;
use App\Models\Notification;
use App\Models\PackageOrder;
use App\Models\RelocationRequest;
use App\Models\SecurityLog;
use App\Models\User;
use App\Models\UserLog;
use App\Models\Wallet;
use App\Services\Auth\OtpService;
use App\Support\CustomerPassword;
use App\Support\StoresPublicImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class AccountDeletionService
{
    public function __construct(private readonly OtpService $otp) {}

    /**
     * @return array{challenge_id: string, debug_otp: ?string, resend_after: int}
     */
    public function requestOtp(User $user, string $ip): array
    {
        $this->assertCanStartDeletion($user);

        $challenge = $this->otp->request($user->phone, $ip);

        return [
            'challenge_id' => $challenge['challenge_id'],
            'debug_otp' => $challenge['debug_otp'],
            'resend_after' => (int) config('otp.resend_cooldown'),
        ];
    }

    /**
     * @return array{challenge_id: string, debug_otp: ?string, resend_after: int}|null
     */
    /**
     * Always issues an OTP challenge so the public form cannot be used to
     * discover whether a phone number has a CG-NET account.
     *
     * @return array{challenge_id: string, debug_otp: ?string, resend_after: int}
     */
    public function requestWebOtp(string $phone, string $ip): array
    {
        $challenge = $this->otp->request($phone, $ip);

        return [
            'challenge_id' => $challenge['challenge_id'],
            'debug_otp' => $challenge['debug_otp'],
            'resend_after' => (int) config('otp.resend_cooldown'),
        ];
    }

    /**
     * @return array{deletion_reference: string, deletion_status: string}
     */
    public function requestAuthenticatedDeletion(
        User $user,
        string $password,
        string $challengeId,
        string $code,
    ): array {
        CustomerPassword::verify($user, $password);
        $this->assertOtpMatchesUser($user, $challengeId, $code);

        return $this->queueDeletion($user);
    }

    /**
     * @return array{deletion_reference: string, deletion_status: string}|null
     */
    public function requestWebDeletion(string $phone, string $challengeId, string $code): ?array
    {
        $verificationToken = $this->otp->verify($challengeId, $code);

        return $this->otp->consumeVerificationToken($verificationToken, function (string $verifiedPhone) use ($phone): ?array {
            if (! hash_equals($verifiedPhone, $phone)) {
                throw new ApiMessageException(MessageCode::AuthOtpFailed);
            }

            $user = User::query()->where('phone', $verifiedPhone)->first();
            if ($user === null) {
                return null;
            }

            return $this->queueDeletion($user);
        });
    }

    /**
     * @return array{deletion_reference: string, deletion_status: string}
     */
    public function queueDeletion(User $user): array
    {
        $result = DB::transaction(function () use ($user): array {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (
                in_array($locked->deletion_status, [
                    AccountDeletionStatus::Pending,
                    AccountDeletionStatus::Processing,
                    AccountDeletionStatus::Completed,
                ], true)
            ) {
                return [
                    'user_id' => $locked->id,
                    'deletion_reference' => (string) $locked->deletion_reference,
                    'deletion_status' => $locked->deletion_status->value,
                    'dispatch' => $locked->deletion_status === AccountDeletionStatus::Pending,
                ];
            }

            $reference = $locked->deletion_reference ?: (string) Str::uuid();

            $locked->forceFill([
                'status' => UserStatus::Deleted,
                'deletion_status' => AccountDeletionStatus::Pending,
                'deletion_requested_at' => $locked->deletion_requested_at ?? now(),
                'deletion_reference' => $reference,
                'deletion_failure_reason' => null,
            ])->save();

            $locked->revokeSessions();

            UserLog::query()->create([
                'user_id' => $locked->id,
                'event' => UserLogEvent::AccountDeletionRequested->value,
                'ip_address' => null,
                'user_agent' => null,
                'metadata' => ['deletion_reference' => $reference],
            ]);

            return [
                'user_id' => $locked->id,
                'deletion_reference' => $reference,
                'deletion_status' => AccountDeletionStatus::Pending->value,
                'dispatch' => true,
            ];
        });

        if ($result['dispatch']) {
            ProcessAccountDeletionJob::dispatch($result['user_id']);
        }

        $fresh = User::withTrashed()->find($result['user_id']);

        return [
            'deletion_reference' => $result['deletion_reference'],
            'deletion_status' => $fresh?->deletion_status?->value ?? $result['deletion_status'],
        ];
    }

    public function process(int $userId): void
    {
        $user = User::withTrashed()->find($userId);
        if ($user === null) {
            return;
        }

        if ($user->deletion_status === AccountDeletionStatus::Completed && $user->trashed()) {
            return;
        }

        $user->forceFill([
            'status' => UserStatus::Deleted,
            'deletion_status' => AccountDeletionStatus::Processing,
            'deletion_failure_reason' => null,
        ])->save();

        try {
            DB::transaction(function () use ($user): void {
                $this->anonymizePersonalData($user->fresh() ?? $user);
            });
        } catch (Throwable $exception) {
            $user->forceFill([
                'deletion_status' => AccountDeletionStatus::Failed,
                'deletion_failure_reason' => 'processing_failed',
            ])->save();

            throw $exception;
        }
    }

    public function statusForReference(string $reference): ?array
    {
        $user = User::withTrashed()->where('deletion_reference', $reference)->first();
        if ($user === null || $user->deletion_status === null) {
            return null;
        }

        return [
            'deletion_reference' => $user->deletion_reference,
            'deletion_status' => $user->deletion_status->value,
            'deletion_requested_at' => $user->deletion_requested_at?->toIso8601String(),
            'deletion_completed_at' => $user->deletion_completed_at?->toIso8601String(),
        ];
    }

    /**
     * @return int|null Number of redacted groups, or null when retention is unconfigured.
     */
    public function purgeExpiredRetention(): ?int
    {
        $financialDays = config('account_deletion.financial_retention_days');
        $operationalDays = config('account_deletion.operational_retention_days');

        if (! is_numeric($financialDays) && ! is_numeric($operationalDays)) {
            return null;
        }

        $groups = 0;

        if (is_numeric($financialDays) && (int) $financialDays > 0) {
            $cutoff = now()->subDays((int) $financialDays);
            $userIds = User::onlyTrashed()
                ->where('deletion_status', AccountDeletionStatus::Completed)
                ->where('deletion_completed_at', '<=', $cutoff)
                ->pluck('id');

            if ($userIds->isNotEmpty()) {
                BillPayment::query()
                    ->whereIn('ledger_transaction_id', function ($query) use ($userIds): void {
                        $query->select('ledger_transactions.id')
                            ->from('ledger_transactions')
                            ->join('wallets', 'wallets.id', '=', 'ledger_transactions.wallet_id')
                            ->whereIn('wallets.user_id', $userIds);
                    })
                    ->update([
                        'broadband_account_number' => null,
                        'snapshot' => null,
                        'external_response' => null,
                        'remark' => null,
                    ]);
                $groups++;
            }
        }

        if (is_numeric($operationalDays) && (int) $operationalDays > 0) {
            $cutoff = now()->subDays((int) $operationalDays);
            $userIds = User::onlyTrashed()
                ->where('deletion_status', AccountDeletionStatus::Completed)
                ->where('deletion_completed_at', '<=', $cutoff)
                ->pluck('id');

            if ($userIds->isNotEmpty()) {
                InstallationApplication::withTrashed()->whereIn('user_id', $userIds)->update([
                    'note' => null,
                    'package_detail' => json_encode(['retained' => false]),
                ]);
                FailureReport::withTrashed()->whereIn('user_id', $userIds)->update([
                    'description' => '[deleted]',
                ]);
                $groups++;
            }
        }

        return $groups;
    }

    public function retryIncompleteDeletions(): int
    {
        $userIds = User::query()
            ->where('status', UserStatus::Deleted)
            ->whereIn('deletion_status', [
                AccountDeletionStatus::Pending,
                AccountDeletionStatus::Processing,
                AccountDeletionStatus::Failed,
            ])
            ->pluck('id');

        foreach ($userIds as $userId) {
            ProcessAccountDeletionJob::dispatch((int) $userId);
        }

        return $userIds->count();
    }

    public static function anonymizedPhone(int $userId): string
    {
        return 'd'.str_pad((string) $userId, 15, '0', STR_PAD_LEFT);
    }

    private function anonymizePersonalData(User $user): void
    {
        $phone = self::anonymizedPhone($user->id);
        $name = 'Deleted user';

        $user->revokeSessions();

        Wallet::query()->where('user_id', $user->id)->update([
            'status' => WalletStatus::Frozen->value,
        ]);

        CustomerPackage::withTrashed()->where('user_id', $user->id)->update([
            'username' => null,
            'password' => null,
        ]);

        PackageOrder::query()->where('user_id', $user->id)->update([
            'activation_password' => null,
            'account' => null,
        ]);

        $walletId = Wallet::query()->where('user_id', $user->id)->value('id');
        if ($walletId !== null) {
            $ledgerIds = DB::table('ledger_transactions')->where('wallet_id', $walletId)->pluck('id');
            DB::table('ledger_transactions')->where('wallet_id', $walletId)->update([
                'ip_address' => null,
                'user_agent' => null,
            ]);
            if ($ledgerIds->isNotEmpty()) {
                BillPayment::query()->whereIn('ledger_transaction_id', $ledgerIds)->update([
                    'broadband_account_number' => 'DEL-'.$user->id,
                ]);
            }
        }

        $installationIds = InstallationApplication::withTrashed()->where('user_id', $user->id)->pluck('id');
        if ($installationIds->isNotEmpty()) {
            $idPhotos = IdPhoto::query()->whereIn('installation_application_id', $installationIds)->get();
            foreach ($idPhotos as $photo) {
                $this->deletePublicFile($photo->image_url);
            }
            IdPhoto::query()->whereIn('installation_application_id', $installationIds)->delete();
        }

        InstallationApplication::withTrashed()->where('user_id', $user->id)->update([
            'contact_name' => $name,
            'contact_phone' => $phone,
            'address' => '[deleted]',
            'note' => null,
            'latitude' => null,
            'longitude' => null,
        ]);

        RelocationRequest::withTrashed()->where('user_id', $user->id)->update([
            'contact_name' => $name,
            'contact_phone' => $phone,
            'current_address' => '[deleted]',
            'new_address' => '[deleted]',
            'details' => null,
            'broadband_account_number' => null,
            'latitude' => null,
            'longitude' => null,
            'accuracy' => null,
            'captured_at' => null,
            'location_description' => null,
        ]);

        ChangePlanRequest::withTrashed()->where('user_id', $user->id)->update([
            'contact_name' => $name,
            'contact_phone' => $phone,
            'note' => null,
            'broadband_account_number' => null,
        ]);

        ChangePasswordRequest::withTrashed()->where('user_id', $user->id)->update([
            'contact_name' => $name,
            'contact_phone' => $phone,
            'new_wifi_name' => null,
            'new_password' => '[deleted]',
            'broadband_account_number' => null,
        ]);

        $failureIds = FailureReport::withTrashed()->where('user_id', $user->id)->pluck('id');
        FailureReport::withTrashed()->where('user_id', $user->id)->update([
            'contact_name' => $name,
            'contact_phone' => $phone,
            'description' => '[deleted]',
            'broadband_account_number' => null,
        ]);
        if ($failureIds->isNotEmpty()) {
            $photos = FailurePhoto::withTrashed()->whereIn('failure_report_id', $failureIds)->get();
            foreach ($photos as $photo) {
                $this->deletePublicFile($photo->image_url);
            }
            FailurePhoto::withTrashed()->whereIn('failure_report_id', $failureIds)->update([
                'image_url' => null,
                'label' => null,
            ]);
        }

        $conversationIds = ChatConversation::withTrashed()->where('user_id', $user->id)->pluck('id');
        if ($conversationIds->isNotEmpty()) {
            $messages = ChatMessage::query()->whereIn('conversation_id', $conversationIds)->get();
            foreach ($messages as $message) {
                $this->deletePublicFile($message->attachment_path);
            }
            ChatMessage::query()->whereIn('conversation_id', $conversationIds)->update([
                'message' => '[deleted]',
                'attachment_path' => null,
            ]);
            ChatConversation::withTrashed()->whereIn('id', $conversationIds)->delete();
        }

        Notification::query()->where('user_id', $user->id)->delete();

        UserLog::query()->where('user_id', $user->id)->update([
            'ip_address' => null,
            'user_agent' => null,
            'metadata' => json_encode(['redacted' => true]),
        ]);

        SecurityLog::query()
            ->where('actor_type', User::class)
            ->where('actor_id', $user->id)
            ->update([
                'ip_address' => null,
                'user_agent' => null,
                'metadata' => json_encode(['redacted' => true]),
            ]);

        $user->forceFill([
            'phone' => $phone,
            'name' => $name,
            'password' => Hash::make(Str::password(32)),
            'broadband_account_number' => null,
            'service_type' => null,
            'status' => UserStatus::Deleted,
            'deletion_status' => AccountDeletionStatus::Completed,
            'deletion_completed_at' => now(),
            'deletion_failure_reason' => null,
        ])->save();

        UserLog::query()->create([
            'user_id' => $user->id,
            'event' => UserLogEvent::AccountDeletionCompleted->value,
            'ip_address' => null,
            'user_agent' => null,
            'metadata' => [
                'deletion_reference' => $user->deletion_reference,
            ],
        ]);

        $user->delete();
    }

    private function deletePublicFile(mixed $path): void
    {
        if (! is_string($path) || $path === '') {
            return;
        }

        try {
            StoresPublicImage::delete($path);
        } catch (Throwable) {
            // Missing files must not block anonymization retries.
        }
    }

    private function assertOtpMatchesUser(User $user, string $challengeId, string $code): void
    {
        $verificationToken = $this->otp->verify($challengeId, $code);
        $this->otp->consumeVerificationToken($verificationToken, function (string $phone) use ($user): void {
            if (! hash_equals($user->phone, $phone)) {
                throw new ApiMessageException(MessageCode::AuthOtpFailed);
            }
        });
    }

    private function assertCanStartDeletion(User $user): void
    {
        if (! $this->canStartDeletion($user)) {
            throw new ApiMessageException(MessageCode::UserDeleted, 403);
        }
    }

    private function canStartDeletion(User $user): bool
    {
        return $user->status === UserStatus::Active
            || $user->deletion_status === AccountDeletionStatus::Failed;
    }
}
