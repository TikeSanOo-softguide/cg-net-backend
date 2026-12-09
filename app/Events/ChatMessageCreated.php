<?php

namespace App\Events;

use App\Http\Resources\Chat\ChatMessageResource;
use App\Models\ChatMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class ChatMessageCreated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly ChatMessage $message) {}

    public function broadcastOn(): array
    {
        $conversation = $this->message->conversation;
        $channels = [new PrivateChannel('chat.conversation.' . $this->message->conversation_id)];

        if ($conversation?->user_id !== null) {
            array_unshift($channels, new PrivateChannel('App.Models.User.' . $conversation->user_id));
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'chat.message.created';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $conversation = $this->message->conversation;

        // Same shape as the HTTP message payload so clients can de-duplicate by message ID.
        return [
            'channel' => $conversation?->channel->value,
            'conversation_id' => $this->message->conversation_id,
            'status' => $conversation?->status->value,
            'message' => (new ChatMessageResource($this->message))->resolve(),
        ];
    }
}
