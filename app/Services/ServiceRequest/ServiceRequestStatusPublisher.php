<?php

namespace App\Services\ServiceRequest;

use App\Enums\NotificationCategory;
use App\Enums\RequestStatus;
use App\Events\ServiceRequestStatusChanged;
use App\Models\Notification;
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
        ServiceRequestStatusChanged::dispatch($userId, $type, $id, $status, $ticketNumber);

        if (! $sendPush || $status !== RequestStatus::Approved) {
            return;
        }

        $user = User::query()->find($userId);
        if ($user === null) {
            return;
        }

        $ticketNumber = $ticketNumber ?: (string) $id;
        $notification = new ServiceRequestStatusNotification(
            type: $type,
            requestId: $id,
            ticketNumber: $ticketNumber,
            status: $status->value,
        );
        $templateData = ['status' => $status->value];
        foreach (['en', 'my', 'zh'] as $locale) {
            $content = $notification->content($locale);
            $templateData["title_{$locale}"] = $content['title'];
            $templateData["body_{$locale}"] = $content['description'];
        }

        Notification::query()->upsert(
            [
                [
                    'user_id' => $user->id,
                    'category' => NotificationCategory::ServiceUpdate->value,
                    'is_read' => false,
                    'action_type' => $type,
                    'action_id' => (string) $id,
                    'template_data' => json_encode($templateData, JSON_THROW_ON_ERROR),
                ],
            ],
            ['user_id', 'action_type', 'action_id'],
            ['category', 'is_read', 'template_data'],
        );

        try {
            $user->notify($notification);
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
