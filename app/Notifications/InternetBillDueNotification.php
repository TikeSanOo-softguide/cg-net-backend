<?php

namespace App\Notifications;

use App\Enums\NotificationActionType;
use App\Enums\NotificationCategory;
use App\Models\User;
use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmChannel;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

class InternetBillDueNotification extends Notification
{
    private readonly FcmDeliveryFailureState $deliveryFailureState;

    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $actionId,
    ) {
        $this->deliveryFailureState = new FcmDeliveryFailureState();
    }

    public function markDeliveryFailed(): void
    {
        $this->deliveryFailureState->markFailed();
    }

    public function hadDeliveryFailures(): bool
    {
        return $this->deliveryFailureState->hasFailed();
    }

    /**
     * @return list<class-string>
     */
    public function via(User $notifiable): array
    {
        return $notifiable->deviceTokens()->exists() ? [FcmChannel::class] : [];
    }

    public function toFcm(User $notifiable): FcmMessage
    {
        $unreadCount = $notifiable->unreadAppNotificationCount();
        $data = [
            'type' => 'user_notification',
            'category' => NotificationCategory::BillAlert->value,
            'action_type' => NotificationActionType::FtthBill->value,
            'action_id' => $this->actionId,
            'unread_count' => (string) $unreadCount,
        ];

        return (new FcmMessage(notification: new FcmNotification(title: $this->title, body: $this->body)))
            ->data($data)
            ->custom([
                'webpush' => [
                    'headers' => ['Urgency' => 'high'],
                    'notification' => [
                        'title' => $this->title,
                        'body' => $this->body,
                        'data' => $data,
                    ],
                ],
            ])
            ->android(['priority' => 'high'])
            ->ios(['payload' => ['aps' => ['sound' => 'default', 'badge' => $unreadCount]]]);
    }
}
