<?php

namespace App\Events;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class ChatMessageReceiptsUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  list<int>  $messageIds
     */
    public function __construct(public readonly ChatConversation $conversation, public readonly array $messageIds) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('chat.conversation.' . $this->conversation->id)];
    }

    public function broadcastAs(): string
    {
        return 'chat.message.receipts.updated';
    }

    /**
     * @return array{conversation_id: int, messages: array<int, array{id: int, is_read: bool, read_at: string|null}>}
     */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversation->id,
            'messages' => ChatMessage::query()
                ->whereIn('id', $this->messageIds)
                ->get(['id', 'is_read', 'read_at'])
                ->map(
                    fn(ChatMessage $message) => [
                        'id' => $message->id,
                        'is_read' => $message->is_read,
                        'read_at' => $message->read_at?->toISOString(),
                    ],
                )
                ->all(),
        ];
    }
}
