<?php

namespace App\Models;

use App\Enums\ChatConversationChannel;
use App\Enums\ChatConversationStatus;
use Database\Factories\ChatConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'user_id',
    'agent_id',
    'channel',
    'current_step_id',
    'status',
])]
class ChatConversation extends Model
{
    /** @use HasFactory<ChatConversationFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'channel' => ChatConversationChannel::class,
            'status' => ChatConversationStatus::class,
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', ChatConversationStatus::activeValues());
    }

    public function canSendMessage(): bool
    {
        if ($this->channel === ChatConversationChannel::Staff) {
            return $this->status === ChatConversationStatus::WithAgent
                || (
                    $this->status === ChatConversationStatus::Open &&
                    $this->agent_id !== null
                );
        }

        return $this->status->isLive();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'agent_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'conversation_id');
    }

    public function currentStep(): BelongsTo
    {
        return $this->belongsTo(
            ChatFlowStep::class,
            'current_step_id'
        );
    }

    public function latestMessage()
    {
        return $this->hasOne(ChatMessage::class, 'conversation_id')
            ->latestOfMany();
    }
}
