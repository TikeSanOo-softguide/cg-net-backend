<?php

namespace App\Http\Controllers\Support\ChatConversations;

use App\Enums\ChatConversationChannel;
use App\Enums\ChatConversationStatus;
use App\Enums\ChatSenderType;
use App\Enums\QuickReplyCategory;
use App\Events\ChatConversationStatusChanged;
use App\Events\ChatConversationStarted;
use App\Events\ChatMessageCreated;
use App\Events\ChatMessageReceiptsUpdated;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\QuickReply;
use App\Models\User;
use App\Notifications\ChatMessageNotification;
use App\Services\AdminNotification\AdminNotificationReadStatus;
use App\Support\StoresPublicImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ChatConversationsController extends Controller
{
    public function index(Request $request, AdminNotificationReadStatus $readStatus)
    {
        $search = $request->string('search')->trim()->toString();
        $status = $request->string('status')->toString();
        $channel =
            $status === ChatConversationStatus::Bot->value
                ? ChatConversationChannel::Bot
                : ChatConversationChannel::Staff;
        $selectedId = $request->integer('conversation');

        $selectedConversation = null;

        if ($selectedId) {
            $selectedConversation = ChatConversation::query()->find($selectedId);

            if ($selectedConversation?->user_id !== null) {
                $selectedConversation = ChatConversation::query()
                    ->where('user_id', $selectedConversation->user_id)
                    ->where('channel', $selectedConversation->channel->value)
                    ->latest('id')
                    ->first();
            }

            if ($selectedConversation && $selectedConversation->channel !== $channel) {
                $selectedConversation = null;
            }

            if ($selectedConversation) {
                $selectedConversation->load(['user:id,name', 'agent:id,username', 'currentStep.options']);
                $this->markHistoryAsRead($selectedConversation);
                $this->loadConversationHistory($selectedConversation);
            }
        }

        $latestConversations = ChatConversation::query()
            ->where('chat_conversations.channel', $channel->value)
            ->where(function ($query) {
                $query->whereNull('chat_conversations.user_id')->orWhereNotExists(function ($query) {
                    $query
                        ->selectRaw('1')
                        ->from('chat_conversations as newer_conversations')
                        ->whereColumn('newer_conversations.user_id', 'chat_conversations.user_id')
                        ->whereColumn('newer_conversations.channel', 'chat_conversations.channel')
                        ->whereColumn('newer_conversations.id', '>', 'chat_conversations.id')
                        ->whereNull('newer_conversations.deleted_at');
                });
            });
        $totalConversationCount = (clone $latestConversations)->count();

        $conversations = $latestConversations
            ->with([
                'user:id,name',
                'agent:id,username',
                'latestMessage' => function ($query) {
                    $query->select([
                        'chat_messages.id',
                        'chat_messages.conversation_id',
                        'chat_messages.sender_type',
                        'chat_messages.message',
                        'chat_messages.attachment_path',
                        'chat_messages.created_at',
                        'chat_messages.is_read',
                        'chat_messages.read_at',
                    ]);
                },
            ])
            ->withCount([
                'messages as unread_count' => function ($query) {
                    $query
                        ->where('sender_type', 'customer')
                        ->where('is_read', false)
                        ->whereNull('read_at');
                },
            ])
            ->when($search, function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query
                        ->whereHas('user', fn($userQuery) => $userQuery->whereLike('name', "%{$search}%"))
                        ->orWhereHas(
                            'messages',
                            fn($messageQuery) => $messageQuery->whereLike('message', "%{$search}%"),
                        )
                        ->orWhereExists(function ($historyQuery) use ($search) {
                            $historyQuery
                                ->selectRaw('1')
                                ->from('chat_conversations as history_conversations')
                                ->join(
                                    'chat_messages as history_messages',
                                    'history_messages.conversation_id',
                                    '=',
                                    'history_conversations.id',
                                )
                                ->whereColumn('history_conversations.user_id', 'chat_conversations.user_id')
                                ->whereColumn('history_conversations.channel', 'chat_conversations.channel')
                                ->whereLike('history_messages.message', "%{$search}%")
                                ->whereNull('history_conversations.deleted_at');
                        });
                });
            })
            ->when($status === 'unread', function ($query) {
                $query->where(function ($query) {
                    $query
                        ->whereHas('messages', function ($messageQuery) {
                            $messageQuery
                                ->where('sender_type', ChatSenderType::Customer->value)
                                ->where('is_read', false)
                                ->whereNull('read_at');
                        })
                        ->orWhereExists(function ($historyQuery) {
                            $historyQuery
                                ->selectRaw('1')
                                ->from('chat_conversations as unread_conversations')
                                ->join(
                                    'chat_messages as unread_messages',
                                    'unread_messages.conversation_id',
                                    '=',
                                    'unread_conversations.id',
                                )
                                ->whereColumn('unread_conversations.user_id', 'chat_conversations.user_id')
                                ->whereColumn('unread_conversations.channel', 'chat_conversations.channel')
                                ->whereNull('unread_conversations.deleted_at')
                                ->where('unread_messages.sender_type', ChatSenderType::Customer->value)
                                ->where('unread_messages.is_read', false)
                                ->whereNull('unread_messages.read_at');
                        });
                });
            })
            ->when($status !== '' && $status !== 'unread' && $status !== ChatConversationStatus::Bot->value, function (
                $query,
            ) use ($status) {
                if ($status === ChatConversationStatus::Open->value) {
                    $query->whereIn('status', [
                        ChatConversationStatus::Open->value,
                        ChatConversationStatus::WithAgent->value,
                    ]);
                } else {
                    $query->where('status', $status);
                }
            })
            ->latest('updated_at')
            ->get();

        $conversations->each(function (ChatConversation $conversation) {
            $message = $conversation->latestMessage;

            if ($message) {
                $message->setAttribute('attachment_url', StoresPublicImage::url($message->attachment_path));
            }
        });

        if (!$selectedConversation && $conversations->isNotEmpty()) {
            $selectedConversation = ChatConversation::query()
                ->with(['user:id,name', 'agent:id,username', 'currentStep.options'])
                ->find($conversations->first()->id);

            if ($selectedConversation) {
                $this->markHistoryAsRead($selectedConversation);
                $this->loadConversationHistory($selectedConversation);
            }
        }

        if ($selectedConversation) {
            $notificationConversationId = $selectedId ?: $selectedConversation->id;
            $unreadNotificationIds = $readStatus->unreadReferenceIds(
                (int) $request->user()->getAuthIdentifier(),
                'chat_conversation',
                [$notificationConversationId],
            );
            $selectedConversation->setAttribute(
                'notification_unread',
                in_array($notificationConversationId, $unreadNotificationIds, true),
            );
            $selectedConversation->setAttribute('notification_reference_id', $notificationConversationId);
        }

        $userIds = $conversations->pluck('user_id')->filter()->unique();

        if ($userIds->isNotEmpty()) {
            $unreadCounts = DB::table('chat_messages')
                ->join(
                    'chat_conversations as history_conversations',
                    'history_conversations.id',
                    '=',
                    'chat_messages.conversation_id',
                )
                ->whereIn('history_conversations.user_id', $userIds)
                ->where('history_conversations.channel', $channel->value)
                ->whereNull('history_conversations.deleted_at')
                ->where('chat_messages.sender_type', ChatSenderType::Customer->value)
                ->where('chat_messages.is_read', false)
                ->whereNull('chat_messages.read_at')
                ->groupBy('history_conversations.user_id')
                ->selectRaw('history_conversations.user_id, COUNT(*) as unread_count')
                ->pluck('unread_count', 'history_conversations.user_id');

            $conversations->each(function (ChatConversation $conversation) use ($unreadCounts, $selectedConversation) {
                if ($conversation->user_id !== null) {
                    $count = (int) ($unreadCounts[$conversation->user_id] ?? 0);

                    if (
                        ($conversation->user_id !== null &&
                            $selectedConversation?->user_id === $conversation->user_id) ||
                        ($conversation->user_id === null && $selectedConversation?->id === $conversation->id)
                    ) {
                        $count = 0;
                    }

                    $conversation->setAttribute('unread_count', $count);
                } elseif ($selectedConversation?->id === $conversation->id) {
                    $conversation->setAttribute('unread_count', 0);
                }
            });
        }

        $quickReplies = QuickReply::query()
            ->orderBy('keyword')
            ->get(['id', 'keyword', 'category', 'response_en', 'response_my', 'response_zh']);

        return Inertia::render('Support/chatConversations/Index', [
            'conversations' => $conversations,
            'totalConversationCount' => $totalConversationCount,
            'selectedConversation' => $selectedConversation,
            'quickReplies' => $quickReplies,
            'quickReplyCategories' => array_map(
                fn(QuickReplyCategory $category) => $category->value,
                QuickReplyCategory::cases(),
            ),
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function searchCustomers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($validated['search'] ?? '');
        $phoneSearch = preg_replace('/\D+/', '', $search) ?? '';
        $phoneSearches = $phoneSearch === '' ? [] : [$phoneSearch];

        if (str_starts_with($phoneSearch, '09')) {
            $phoneSearches[] = '95' . substr($phoneSearch, 1);
        } elseif (str_starts_with($phoneSearch, '959')) {
            $phoneSearches[] = '0' . substr($phoneSearch, 2);
        }

        $customers = User::query()
            ->when($search !== '', function ($query) use ($search, $phoneSearches) {
                $query->where(function ($query) use ($search, $phoneSearches) {
                    $query->whereLike('name', "%{$search}%");

                    foreach (array_unique($phoneSearches) as $phoneSearch) {
                        $query->orWhereLike('phone', "%{$phoneSearch}%");
                    }
                });
            })
            ->orderBy('name')
            ->limit($search === '' ? 50 : 20)
            ->get(['id', 'name', 'phone']);

        return response()->json(['customers' => $customers]);
    }

    public function startConversation(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:users,id'],
        ]);
        /** @var Admin $admin */
        $admin = $request->user();

        [$conversation, $previousStatus, $statusChanged] = DB::transaction(function () use ($validated, $admin) {
            $customer = User::query()->lockForUpdate()->findOrFail($validated['customer_id']);
            $conversation = ChatConversation::query()
                ->where('user_id', $customer->id)
                ->where('channel', ChatConversationChannel::Staff->value)
                ->whereIn('status', ChatConversationStatus::activeValues())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            $previousStatus = null;
            $statusChanged = false;

            if ($conversation) {
                if (
                    $conversation->canSendMessage() &&
                    $conversation->agent_id !== null &&
                    (int) $conversation->agent_id !== (int) $admin->id
                ) {
                    throw ValidationException::withMessages([
                        'customer_id' => 'This customer is already chatting with another agent.',
                    ]);
                }

                if (
                    $conversation->status !== ChatConversationStatus::WithAgent ||
                    (int) $conversation->agent_id !== (int) $admin->id
                ) {
                    $previousStatus = $conversation->status;
                    $statusChanged = true;
                    $conversation->update([
                        'status' => ChatConversationStatus::WithAgent,
                        'agent_id' => $admin->id,
                    ]);
                }
            } else {
                $conversation = ChatConversation::query()->create([
                    'user_id' => $customer->id,
                    'agent_id' => $admin->id,
                    'channel' => ChatConversationChannel::Staff,
                    'status' => ChatConversationStatus::WithAgent,
                ]);
                $statusChanged = true;
            }

            $conversation->touch();

            return [$conversation, $previousStatus, $statusChanged];
        });

        if ($statusChanged) {
            rescue(fn() => ChatConversationStatusChanged::dispatch($conversation, $previousStatus));
        }

        return to_route('support.conversations.chat-conversations.index', [
            'conversation' => $conversation->id,
        ]);
    }

    private function loadConversationHistory(ChatConversation $conversation): void
    {
        $conversationIds = ChatConversation::query()
            ->when(
                $conversation->user_id !== null,
                fn($query) => $query->where('user_id', $conversation->user_id),
                fn($query) => $query->whereKey($conversation->id),
            )
            ->where('channel', $conversation->channel->value)
            ->select('id');

        $messages = ChatMessage::query()
            ->whereIn('conversation_id', $conversationIds)
            ->with('replyTo:id,sender_type,message,created_at')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $messages->each(
            fn(ChatMessage $message) => $message->setAttribute(
                'attachment_url',
                StoresPublicImage::url($message->attachment_path),
            ),
        );

        $conversation->setRelation('messages', $messages);
    }

    private function markHistoryAsRead(ChatConversation $conversation): void
    {
        $conversationIds = ChatConversation::query()
            ->when(
                $conversation->user_id !== null,
                fn($query) => $query->where('user_id', $conversation->user_id),
                fn($query) => $query->whereKey($conversation->id),
            )
            ->where('channel', $conversation->channel->value)
            ->select('id');

        $customerMessages = DB::table('chat_messages')
            ->whereIn('conversation_id', $conversationIds)
            ->where('sender_type', ChatSenderType::Customer->value)
            ->where('is_read', false)
            ->whereNull('read_at')
            ->select('id');
        $unreadIds = (clone $customerMessages)->pluck('id')->all();

        if ($unreadIds !== []) {
            DB::table('chat_messages')
                ->whereIn('id', $unreadIds)
                ->update(['is_read' => true, 'read_at' => now()]);
        }

        if ($unreadIds !== []) {
            rescue(fn() => ChatMessageReceiptsUpdated::dispatch($conversation, $unreadIds));
        }
    }

    public function sendMessage(Request $request, ChatConversation $conversation)
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'reply_to_message_id' => [
                'nullable',
                'integer',
                Rule::exists('chat_messages', 'id')->where('conversation_id', $conversation->id),
            ],
        ]);

        [$message, $conversation, $conversationStarted] = DB::transaction(function () use ($conversation, $validated) {
            $conversation = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);

            if ($conversation->status === ChatConversationStatus::Closed) {
                throw ValidationException::withMessages([
                    'conversation' => 'This conversation is closed and cannot receive new messages.',
                ]);
            }

            if (!$conversation->canSendMessage()) {
                throw ValidationException::withMessages([
                    'conversation' => 'Accept this conversation before sending a message.',
                ]);
            }

            $conversationStarted =
                $conversation->channel === ChatConversationChannel::Staff &&
                !$conversation->messages()->where('sender_type', ChatSenderType::Agent->value)->exists();
            $message = $conversation->messages()->create([
                'sender_type' => ChatSenderType::Agent,
                'message' => $validated['message'],
                'reply_to_message_id' => $validated['reply_to_message_id'] ?? null,
                'is_read' => false,
            ]);

            $conversation->touch();

            return [$message, $conversation, $conversationStarted];
        });

        if ($conversationStarted) {
            rescue(fn() => ChatConversationStarted::dispatch($conversation));
        }
        rescue(fn() => ChatMessageCreated::dispatch($message));
        if ($conversation->channel === ChatConversationChannel::Staff && $conversation->user) {
            Notification::send(
                $conversation->user,
                new ChatMessageNotification(
                    conversationId: $conversation->id,
                    messageId: $message->id,
                    channel: $conversation->channel,
                    status: $conversation->status->value,
                    message: $message->message ?? '',
                ),
            );
        }

        return back();
    }

    public function accept(Request $request, ChatConversation $conversation)
    {
        $this->assignToAgent($conversation, $request->user());

        return back();
    }

    public function close(Request $request, ChatConversation $conversation)
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);

        [$conversation, $message, $previousStatus] = DB::transaction(function () use ($conversation, $validated) {
            $conversation = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);

            if ($conversation->status === ChatConversationStatus::Closed) {
                throw ValidationException::withMessages([
                    'conversation' => 'This conversation is already closed.',
                ]);
            }

            $previousStatus = $conversation->status;

            $message = $conversation->messages()->create([
                'sender_type' => ChatSenderType::Agent,
                'message' => $validated['message'],
                'is_read' => true,
            ]);

            $conversation->update([
                'status' => ChatConversationStatus::Closed,
            ]);

            return [$conversation, $message, $previousStatus];
        });

        rescue(fn() => ChatMessageCreated::dispatch($message));
        rescue(fn() => ChatConversationStatusChanged::dispatch($conversation, $previousStatus));

        return back();
    }

    public function updateStatus(Request $request, ChatConversation $conversation)
    {
        $validated = $request->validate([
            'status' => ['required', 'in:open,waiting_agent'],
        ]);

        if ($validated['status'] === ChatConversationStatus::Open->value) {
            $this->assignToAgent($conversation, $request->user());

            return back();
        }

        [$conversation, $previousStatus] = DB::transaction(function () use ($conversation) {
            $conversation = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);

            $this->ensureNotClosed($conversation);

            if (!$conversation->canSendMessage()) {
                throw ValidationException::withMessages([
                    'conversation' => 'Only live conversations can be returned to the waiting queue.',
                ]);
            }

            $previousStatus = $conversation->status;

            $conversation->update([
                'status' => ChatConversationStatus::WaitingAgent,
                'agent_id' => null,
            ]);

            return [$conversation, $previousStatus];
        });

        rescue(fn() => ChatConversationStatusChanged::dispatch($conversation, $previousStatus));

        return back();
    }

    private function assignToAgent(ChatConversation $conversation, Admin $admin): void
    {
        $result = DB::transaction(function () use ($conversation, $admin) {
            $conversation = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);

            $this->ensureNotClosed($conversation);

            if ($conversation->canSendMessage()) {
                if ((int) $conversation->agent_id === (int) $admin->id) {
                    return null;
                }

                throw ValidationException::withMessages([
                    'conversation' => 'This conversation has already been accepted by another agent.',
                ]);
            }

            if (!$conversation->status->isWaiting()) {
                throw ValidationException::withMessages([
                    'conversation' => 'The customer has not requested an agent yet.',
                ]);
            }

            $previousStatus = $conversation->status;

            $conversation->update([
                'status' => ChatConversationStatus::WithAgent,
                'agent_id' => $admin->id,
            ]);

            $message = $conversation->messages()->create([
                'sender_type' => ChatSenderType::System,
                'message' => "{$admin->username} has joined the conversation.",
                'is_read' => true,
            ]);

            return [$conversation, $message, $previousStatus];
        });

        if ($result === null) {
            return;
        }

        [$conversation, $message, $previousStatus] = $result;

        rescue(fn() => ChatMessageCreated::dispatch($message));
        rescue(fn() => ChatConversationStatusChanged::dispatch($conversation, $previousStatus));
    }

    private function ensureNotClosed(ChatConversation $conversation): void
    {
        if ($conversation->status === ChatConversationStatus::Closed) {
            throw ValidationException::withMessages([
                'conversation' =>
                    'Closed conversations cannot be reopened. The customer must start a new conversation.',
            ]);
        }
    }

    public function useQuickReply(Request $request, ChatConversation $conversation, QuickReply $quickReply)
    {
        $language = $request->string('language')->toString();

        if (!in_array($language, ['en', 'my', 'zh'], true)) {
            $language = 'en';
        }

        $field = match ($language) {
            'my' => 'response_my',
            'zh' => 'response_zh',
            default => 'response_en',
        };

        return response()->json([
            'message' => $quickReply->{$field},
        ]);
    }
}
