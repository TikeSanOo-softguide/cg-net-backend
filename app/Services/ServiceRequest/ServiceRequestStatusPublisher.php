<?php

namespace App\Services\ServiceRequest;

use App\Enums\RequestStatus;
use App\Events\ServiceRequestStatusChanged;
use App\Models\User;
use App\Notifications\ServiceRequestStatusNotification;
use Illuminate\Support\Facades\Log;

class ServiceRequestStatusPublisher
{
    public function publish(
        int $userId,
        string $type,
        int $id,
        RequestStatus $status,
        ?string $ticketNumber,
        bool $sendPush = true,
    ): void {
        ServiceRequestStatusChanged::dispatch(
            $userId,
            $type,
            $id,
            $status,
            $ticketNumber,
        );

        if (! $sendPush) {
            return;
        }

        $user = User::query()->find($userId);
        if ($user === null) {
            return;
        }

        try {
            $user->notify(new ServiceRequestStatusNotification(
                type: $type,
                requestId: $id,
                ticketNumber: $ticketNumber ?: (string) $id,
                status: $status->value,
            ));
        } catch (\Throwable $exception) {
            Log::error('Unable to queue service request status notification.', [
                'user_id' => $userId,
                'type' => $type,
                'request_id' => $id,
                'status' => $status->value,
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    public static function status(mixed $value): RequestStatus
    {
        return $value instanceof RequestStatus ? $value : RequestStatus::from((string) $value);
    }
}
