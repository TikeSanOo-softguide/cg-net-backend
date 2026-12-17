<?php

namespace App\Models;

use App\Enums\ChatSenderType;
use Database\Factories\ChatMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[
    Fillable([
        'conversation_id',
        'sender_type',
        'message',
        'language',
        'attachment_path',
        'option_id',
        'step_id',
        'is_read',
        'read_at',
        'reply_to_message_id',
    ]),
]
class ChatMessage extends Model
{
    /** @use HasFactory<ChatMessageFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'sender_type' => ChatSenderType::class,
            'is_read' => 'boolean',
            'read_at' => 'immutable_datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(ChatFlowStep::class, 'step_id');
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(ChatFlowOption::class, 'option_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_message_id');
    }
}
