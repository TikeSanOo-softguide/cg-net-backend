<?php

namespace App\Notifications;

use App\Enums\ChatConversationChannel;
use App\Models\User;
use App\Support\FcmPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmChannel;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

class ChatMessageNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $conversationId,
        public readonly int $messageId,
        public readonly ChatConversationChannel $channel,
        public readonly string $status,
        public readonly string $message,
    ) {
        $this->afterCommit();
        $this->onQueue('notifications');
    }

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return $notifiable->deviceTokens()->exists() ? [FcmChannel::class] : [];
    }

    public function toFcm(User $notifiable): FcmMessage
    {
        $title = match ($notifiable->lang) {
            'my' => 'Chen Guang',
            'zh' => '晨光',
            default => 'Chen Guang',
        };
        $body = mb_substr($this->message, 0, 160);
        $data = [
            'type' => 'chat_conversation',
            'channel' => $this->channel->value,
            'conversation_id' => (string) $this->conversationId,
            'message_id' => (string) $this->messageId,
            'status' => $this->status,
        ];

        return (new FcmMessage(notification: new FcmNotification(title: $title, body: $body)))
            ->data($data)
            ->custom([
                'webpush' => [
                    'headers' => ['Urgency' => 'high'],
                    'notification' => [
                        'title' => $title,
                        'body' => $body,
                        'data' => $data,
                    ],
                ],
            ])
            ->android(FcmPush::android())
            ->ios(FcmPush::ios());
    }
}
