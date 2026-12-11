<?php

namespace App\Events;

use App\Models\ChatConversation;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class ChatConversationStarted implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly ChatConversation $conversation) {}

    public function broadcastOn(): array
    {
        if ($this->conversation->user_id === null) {
            return [];
        }

        return [new PrivateChannel('App.Models.User.'.$this->conversation->user_id)];
    }

    public function broadcastAs(): string
    {
        return 'conversation.started';
    }

    /**
     * @return array{channel: string, conversation_id: int, status: string}
     */
    public function broadcastWith(): array
    {
        return [
            'channel' => $this->conversation->channel->value,
            'conversation_id' => $this->conversation->id,
            'status' => $this->conversation->status->value,
        ];
    }
}
