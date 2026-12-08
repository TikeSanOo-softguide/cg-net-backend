<?php

namespace App\Notifications;

use App\Enums\NotificationCategory;
use App\Enums\NotificationTemplateType;
use App\Models\NotificationTemplate;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmChannel;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

class InstallationApplicationStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly NotificationTemplateType $templateType,
        public readonly int $applicationId,
        public readonly string $ticketNumber,
        public readonly string $status,
    ) {
        $this->afterCommit();
        $this->onQueue('notifications');
    }

    public function via(User $notifiable): array
    {
        return $notifiable->deviceTokens()->exists() ? [FcmChannel::class] : [];
    }

    public function toFcm(User $notifiable): FcmMessage
    {
        $template = NotificationTemplate::query()->where('type', $this->templateType->value)->first();
        $content = $template
            ? $template->render($notifiable->lang ?? 'en', ['ticket_number' => $this->ticketNumber])
            : ['title' => 'Installation application updated', 'description' => 'Status: ' . $this->status];

        $unreadCount = $notifiable->unreadAppNotificationCount();
        $data = [
            'type' => 'installation_application',
            'category' => NotificationCategory::ServiceUpdate->value,
            'action_type' => 'installation_application',
            'action_id' => (string) $this->applicationId,
            'status' => $this->status,
            'ticket_number' => $this->ticketNumber,
            'unread_count' => (string) $unreadCount,
        ];

        return (new FcmMessage(
            notification: new FcmNotification(title: $content['title'], body: $content['description']),
        ))
            ->data($data)
            ->android(['priority' => 'high'])
            ->ios(['payload' => ['aps' => ['sound' => 'default', 'badge' => $unreadCount]]]);
    }
}
