<?php

namespace App\Http\Controllers\Api\ChatFlow;

use App\Enums\ChatConversationChannel;
use App\Enums\MessageCode;
use App\Enums\ChatConversationStatus;
use App\Enums\ChatFlowOptionAction;
use App\Enums\ChatSenderType;
use App\Events\ChatConversationStatusChanged;
use App\Events\ChatMessageCreated;
use App\Events\ChatMessageReceiptsUpdated;
use App\Events\LiveChatRequested;
use App\Http\Controllers\Controller;
use App\Http\Resources\Chat\ChatMessageResource;
use App\Models\ChatConversation;
use App\Models\ChatFlowOption;
use App\Models\ChatFlowStep;
use App\Models\ChatMessage;
use App\Models\User;
use App\Support\ApiMessage;
use App\Support\StoresPublicImage;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ChatFlowController extends Controller
{
    public function start(Request $request): JsonResponse
    {
        $language = $this->resolveLanguage($request->input('language'));
        $validated = $request->validate([
            'channel' => ['nullable', Rule::enum(ChatConversationChannel::class)],
        ]);
        $channel = ChatConversationChannel::tryFrom($validated['channel'] ?? 'bot') ?? ChatConversationChannel::Bot;
        $user = $this->customer($request);

        [$conversation, $createdMessage, $statusChanged] = DB::transaction(function () use (
            $user,
            $language,
            $channel,
        ) {
            // Serialise start requests per customer so concurrent calls cannot create two active conversations.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $active = $this->activeConversation($user, $channel);

            if ($active) {
                if ($channel === ChatConversationChannel::Staff) {
                    return [$active, null, false];
                }

                if ($active->status->isChatFlow()) {
                    $this->lockFlowSteps();
                    $startStep = $this->getStartStep($language);
                    $active = ChatConversation::query()->lockForUpdate()->findOrFail($active->id);
                    $step = $active->currentStep;

                    if (!$step) {
                        $active->current_step_id = $startStep->id;
                        $active->save();
                        $step = $startStep;
                    }

                    if ($active->messages()->exists()) {
                        return [$active, null, false];
                    }

                    $message = $active->messages()->create([
                        'sender_type' => ChatSenderType::System->value,
                        'message' => $this->localizedValue($step, 'message_' . $language),
                        'language' => $language,
                        'step_id' => $step->id,
                        'is_read' => true,
                    ]);

                    return [$active, $message, false];
                }

                return [$active, null, false];
            }

            if ($channel === ChatConversationChannel::Staff) {
                $conversation = $user->chatConversations()->create([
                    'channel' => ChatConversationChannel::Staff,
                    'current_step_id' => null,
                    'status' => ChatConversationStatus::WaitingAgent,
                ]);

                $message = $conversation->messages()->create([
                    'sender_type' => ChatSenderType::System->value,
                    'message' => __('support.chat_conversations.reply_text_waiting_stage', [], $language),
                    'language' => $language,
                    'is_read' => true,
                ]);

                return [$conversation, $message, true];
            }

            $this->lockFlowSteps();
            $startStep = $this->getStartStep($language);
            $conversation = $user->chatConversations()->create([
                'channel' => ChatConversationChannel::Bot,
                'current_step_id' => $startStep->id,
                'status' => ChatConversationStatus::Bot,
            ]);

            $message = $conversation->messages()->create([
                'sender_type' => ChatSenderType::System->value,
                'message' => $this->localizedValue($startStep, 'message_' . $language),
                'language' => $language,
                'step_id' => $startStep->id,
                'is_read' => true,
            ]);

            return [$conversation, $message, true];
        });

        if ($createdMessage) {
            rescue(fn() => ChatMessageCreated::dispatch($createdMessage));
        }
        if ($statusChanged) {
            rescue(fn() => ChatConversationStatusChanged::dispatch($conversation, null));
            if ($conversation->channel === ChatConversationChannel::Staff) {
                rescue(fn() => LiveChatRequested::dispatch($conversation));
            }
        }

        return response()->json([
            'success' => true,
            'data' => $this->conversationPayload($conversation, $language),
        ]);
    }

    public function current(Request $request): JsonResponse
    {
        $language = $this->resolveLanguage($request->input('language'));
        $validated = $request->validate([
            'conversation_id' => ['nullable', 'integer'],
            'channel' => ['nullable', Rule::enum(ChatConversationChannel::class)],
            'before_id' => ['nullable', 'integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $channel = ChatConversationChannel::tryFrom($validated['channel'] ?? 'bot') ?? ChatConversationChannel::Bot;

        $user = $this->customer($request);
        $conversation = $request->filled('conversation_id')
            ? $this->findCustomerConversation(
                $user,
                (int) $request->input('conversation_id'),
                $request->filled('channel') ? $channel : null,
            )
            : $this->activeConversation($user, $channel) ??
                $user->chatConversations()->where('channel', $channel->value)->latest('id')->first();

        $createdMessage = null;
        if ($conversation?->status->isChatFlow()) {
            [$conversation, $createdMessage] = DB::transaction(function () use ($conversation, $language) {
                $conversation = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);

                if (!$conversation->status->isChatFlow()) {
                    return [$conversation, null];
                }

                $this->lockFlowSteps();
                $step = $conversation->currentStep;

                if (!$step) {
                    $step = $this->getStartStep($language);
                    $conversation->current_step_id = $step->id;
                    $conversation->save();
                }

                if ($conversation->messages()->exists()) {
                    return [$conversation, null];
                }

                $message = $conversation->messages()->create([
                    'sender_type' => ChatSenderType::System->value,
                    'message' => $this->localizedValue($step, 'message_' . $language),
                    'language' => $language,
                    'step_id' => $step->id,
                    'is_read' => true,
                ]);

                return [$conversation, $message];
            });
        }

        if ($createdMessage) {
            rescue(fn() => ChatMessageCreated::dispatch($createdMessage));
        }

        return response()->json([
            'success' => true,
            'data' => $conversation
                ? $this->conversationPayload(
                    $conversation,
                    $language,
                    isset($validated['limit']) ? (int) $validated['limit'] : null,
                    isset($validated['before_id']) ? (int) $validated['before_id'] : null,
                )
                : $this->emptyConversationPayload($channel),
        ]);
    }

    public function selectOption(Request $request): JsonResponse
    {
        $language = $this->resolveLanguage($request->input('language'));
        $validated = $request->validate([
            'option_id' => ['required', 'integer'],
            'conversation_id' => ['nullable', 'integer'],
        ]);

        $user = $this->customer($request);
        $conversation = $request->filled('conversation_id')
            ? $this->findCustomerConversation($user, (int) $request->input('conversation_id'))
            : $this->activeConversation($user, ChatConversationChannel::Bot);

        if (!$conversation) {
            $this->fail(
                MessageCode::ChatNoActive,
                409,
                __('support.chat_conversations.no_active_conversation', [], $language),
            );
        }

        $recoveredPayload = null;

        [$payload, $createdMessages, $recoveredPayload] = DB::transaction(function () use (
            &$conversation,
            &$recoveredPayload,
            $language,
            $validated,
        ) {
            User::query()->whereKey($conversation->user_id)->lockForUpdate()->firstOrFail();
            $conversation = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);

            if (!$conversation->status->isChatFlow()) {
                $this->rejectForState(
                    $conversation,
                    $conversation->status->isWaiting() ? MessageCode::ChatWaitingForAgent : MessageCode::ChatLive,
                    $conversation->status->isWaiting()
                        ? __('support.chat_conversations.conversation_waiting_for_agent', [], $language)
                        : __('support.chat_conversations.conversation_in_live_chat', [], $language),
                );
            }

            $this->lockFlowSteps();
            $option = ChatFlowOption::query()->lockForUpdate()->find((int) $validated['option_id']);

            if (!$option) {
                $this->fail(
                    MessageCode::ChatOptionMissing,
                    404,
                    __('support.chat_conversations.no_chat_flow_option', [], $language),
                );
            }

            if (!$option->is_active) {
                $this->fail(
                    MessageCode::ChatOptionInactive,
                    422,
                    __('support.chat_conversations.this_option_is_no_longer_active', [], $language),
                );
            }

            $currentStep = $conversation->currentStep;

            if (!$currentStep) {
                $startStep = $this->getStartStep($language);
                $conversation->current_step_id = $startStep->id;
                $conversation->save();
                $recoveredPayload = $this->conversationPayload($conversation, $language);

                return [null, collect(), $recoveredPayload];
            }

            if ($option->step_id !== $conversation->current_step_id) {
                $this->fail(
                    MessageCode::ChatStaleOption,
                    409,
                    __('support.chat_conversations.option_no_longer_available', [], $language),
                    [
                        'code' => 'stale_chat_option',
                        'data' => $this->conversationPayload($conversation, $language),
                    ],
                );
            }

            $action = ChatFlowOptionAction::tryFrom($option->action);

            if ($action === null) {
                $this->fail(
                    MessageCode::ChatStaleOption,
                    409,
                    __('support.chat_conversations.option_no_longer_available', [], $language),
                    ['code' => 'stale_chat_option'],
                );
            }

            if ($action === ChatFlowOptionAction::GoToStep) {
                $destination = $option->nextStep()->first();

                if (!$destination) {
                    $this->fail(
                        MessageCode::ChatStaleOption,
                        409,
                        __('support.chat_conversations.option_no_longer_available', [], $language),
                        [
                            'code' => 'stale_chat_option',
                            'data' => $this->conversationPayload($conversation, $language),
                        ],
                    );
                }
            }

            $selectedLabel = $this->localizedValue($option, 'option_' . $language);

            $existingMessageIds = $conversation->messages()->pluck('id');
            if ($action !== ChatFlowOptionAction::GoToUrl) {
                $conversation->messages()->create([
                    'sender_type' => ChatSenderType::Customer->value,
                    'message' => $selectedLabel,
                    'language' => $language,
                    'option_id' => $option->id,
                    'step_id' => $conversation->current_step_id,
                    'is_read' => true,
                ]);
            }

            $result = match ($action) {
                ChatFlowOptionAction::GoToStep => $this->handleGoToStep($conversation, $option, $language),
                ChatFlowOptionAction::GoToUrl => $this->handleGoToUrl($conversation, $option),
                ChatFlowOptionAction::ReplyText => $this->handleReplyText($conversation, $option, $language),
            };

            $conversation->touch();

            $result['data'] = array_merge($this->conversationPayload($conversation, $language), $result['data']);

            $createdMessages = $conversation
                ->messages()
                ->whereNotIn('id', $existingMessageIds)
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();

            return [$result, $createdMessages, null];
        });

        if ($recoveredPayload) {
            $this->fail(
                MessageCode::ChatStaleOption,
                409,
                __('support.chat_conversations.option_no_longer_available', [], $language),
                [
                    'code' => 'stale_chat_option',
                    'data' => $recoveredPayload,
                ],
            );
        }

        foreach ($createdMessages as $message) {
            rescue(fn() => ChatMessageCreated::dispatch($message));
        }

        return response()->json($payload);
    }

    public function navigate(Request $request): JsonResponse
    {
        $language = $this->resolveLanguage($request->input('language'));
        $validated = $request->validate([
            'conversation_id' => ['required', 'integer'],
            'action' => ['required', 'in:main_menu'],
        ]);
        $user = $this->customer($request);
        $conversation = $this->findCustomerConversation($user, (int) $validated['conversation_id']);

        $payload = DB::transaction(function () use (&$conversation, $language) {
            $conversation = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);

            if (!$conversation->status->isChatFlow()) {
                $message = match (true) {
                    $conversation->status->isWaiting() => __(
                        'support.chat_conversations.conversation_waiting_for_agent',
                        [],
                        $language,
                    ),
                    $conversation->status->isLive() => __(
                        'support.chat_conversations.conversation_in_live_chat',
                        [],
                        $language,
                    ),
                    $conversation->status === ChatConversationStatus::Closed => __(
                        'support.chat_conversations.conversation_closed',
                        [],
                        $language,
                    ),
                    default => __('support.chat_conversations.select_chat_flow_option', [], $language),
                };
                $this->rejectForState(
                    $conversation,
                    match (true) {
                        $conversation->status->isWaiting() => MessageCode::ChatWaitingForAgent,
                        $conversation->status->isLive() => MessageCode::ChatLive,
                        $conversation->status === ChatConversationStatus::Closed => MessageCode::ChatClosed,
                        default => MessageCode::ChatSelectOption,
                    },
                    $message,
                );
            }

            $this->lockFlowSteps();
            $startStep = $this->getStartStep($language);
            $conversation->current_step_id = $startStep->id;
            $conversation->save();

            return $this->conversationPayload($conversation, $language);
        });

        return response()->json([
            'success' => true,
            'data' => $payload,
        ]);
    }

    public function sendMessage(Request $request): JsonResponse
    {
        $language = $this->resolveLanguage($request->input('language'));
        $validated = $request->validate([
            'conversation_id' => ['required', 'integer'],
            'message' => ['nullable', 'required_without:image', 'string', 'max:2000'],
            'reply_to_message_id' => [
                'nullable',
                'integer',
                Rule::exists('chat_messages', 'id')->where('conversation_id', (int) $request->input('conversation_id')),
            ],
            'image' => ['nullable', 'required_without:message', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $conversation = $this->findCustomerConversation($this->customer($request), (int) $validated['conversation_id']);

        $message = DB::transaction(function () use ($conversation, $validated, $language) {
            $conversation = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);

            if (!$conversation->status->isLive()) {
                $this->rejectForState(
                    $conversation,
                    match (true) {
                        $conversation->status === ChatConversationStatus::Closed => MessageCode::ChatClosed,
                        $conversation->status->isWaiting() => MessageCode::ChatWaitForJoin,
                        default => MessageCode::ChatSelectOption,
                    },
                    match (true) {
                        $conversation->status === ChatConversationStatus::Closed => __(
                            'support.chat_conversations.conversation_closed',
                            [],
                            $language,
                        ),
                        $conversation->status->isWaiting() => __(
                            'support.chat_conversations.waiting_for_agent',
                            [],
                            $language,
                        ),
                        default => __('support.chat_conversations.select_chat_flow_option', [], $language),
                    },
                );
            }

            $attachmentPath = isset($validated['image'])
                ? StoresPublicImage::store($validated['image'], 'chat/messages')
                : null;

            $message = $conversation->messages()->create([
                'sender_type' => ChatSenderType::Customer->value,
                'message' => $validated['message'] ?? null,
                'attachment_path' => $attachmentPath,
                'reply_to_message_id' => $validated['reply_to_message_id'] ?? null,
                'is_read' => false,
            ]);

            $conversation->touch();

            return $message;
        });

        rescue(fn() => ChatMessageCreated::dispatch($message));

        return response()->json(
            [
                'success' => true,
                'data' => [
                    'conversation_id' => $message->conversation_id,
                    'message' => (new ChatMessageResource($message))->resolve(),
                ],
            ],
            201,
        );
    }

    public function markRead(Request $request, ChatConversation $conversation): JsonResponse
    {
        $conversation = $this->findCustomerConversation($this->customer($request), $conversation->id);
        $validated = $request->validate([
            'last_read_message_id' => [
                'nullable',
                'integer',
                Rule::exists('chat_messages', 'id')->where('conversation_id', $conversation->id),
            ],
        ]);

        $messageIds = $conversation
            ->messages()
            ->where('sender_type', ChatSenderType::Agent->value)
            ->where('is_read', false)
            ->whereNull('read_at')
            ->when(
                isset($validated['last_read_message_id']),
                fn($query) => $query->where('id', '<=', $validated['last_read_message_id']),
            )
            ->pluck('id')
            ->all();

        if ($messageIds !== []) {
            $conversation
                ->messages()
                ->whereIn('id', $messageIds)
                ->update(['is_read' => true, 'read_at' => now()]);
            rescue(fn() => ChatMessageReceiptsUpdated::dispatch($conversation, $messageIds));
        }

        return response()->json([
            'success' => true,
            'marked_read' => count($messageIds),
        ]);
    }

    public function close(Request $request): JsonResponse
    {
        $language = $this->resolveLanguage($request->input('language'));
        $validated = $request->validate([
            'conversation_id' => ['required', 'integer'],
        ]);
        $conversation = $this->findCustomerConversation($this->customer($request), (int) $validated['conversation_id']);

        [$conversation, $message, $previousStatus] = DB::transaction(function () use ($conversation, $language) {
            $conversation = ChatConversation::query()->lockForUpdate()->findOrFail($conversation->id);

            if ($conversation->status === ChatConversationStatus::Closed) {
                return [$conversation, null, null];
            }

            $previousStatus = $conversation->status;
            $conversation->status = ChatConversationStatus::Closed;
            $conversation->save();

            $message = $conversation->messages()->create([
                'sender_type' => ChatSenderType::System->value,
                'message' => __('support.chat_conversations.reply_text_closed', [], $language),
                'language' => $language,
                'is_read' => true,
            ]);

            return [$conversation, $message, $previousStatus];
        });

        if ($message) {
            rescue(fn() => ChatMessageCreated::dispatch($message));
            $this->broadcastStatusChanged($conversation, $previousStatus);
        }

        return response()->json([
            'success' => true,
            'data' => $this->conversationPayload($conversation, $language),
        ]);
    }

    private function handleGoToStep(ChatConversation $conversation, ChatFlowOption $option, string $language): array
    {
        $nextStep = $option->nextStep()->first();

        if (!$nextStep) {
            $this->fail(
                MessageCode::ChatNoNextStep,
                422,
                __('support.chat_conversations.no_valid_next_step', [], $language),
            );
        }

        $conversation->current_step_id = $nextStep->id;
        $conversation->save();

        $conversation->messages()->create([
            'sender_type' => ChatSenderType::System->value,
            'message' => $this->localizedValue($nextStep, 'message_' . $language),
            'language' => $language,
            'option_id' => $option->id,
            'step_id' => $nextStep->id,
            'is_read' => true,
        ]);

        return [
            'success' => true,
            'data' => [
                'conversation_id' => $conversation->id,
                'action' => ChatFlowOptionAction::GoToStep->value,
                'step' => $this->buildStepPayload($nextStep, $language),
            ],
        ];
    }

    private function handleGoToUrl(ChatConversation $conversation, ChatFlowOption $option): array
    {
        return [
            'success' => true,
            'data' => [
                'conversation_id' => $conversation->id,
                'action' => ChatFlowOptionAction::GoToUrl->value,
                'url' => $option->url,
            ],
        ];
    }

    private function handleReplyText(ChatConversation $conversation, ChatFlowOption $option, string $language): array
    {
        $replyText = $this->localizedValue($option, 'reply_text_' . $language) ?? '';

        if ($replyText !== '') {
            $conversation->messages()->create([
                'sender_type' => ChatSenderType::System->value,
                'message' => $replyText,
                'language' => $language,
                'option_id' => $option->id,
                'step_id' => $option->step_id,
                'is_read' => true,
            ]);
        }

        return [
            'success' => true,
            'data' => [
                'conversation_id' => $conversation->id,
                'action' => ChatFlowOptionAction::ReplyText->value,
                'reply' => $replyText,
            ],
        ];
    }

    private function buildStepPayload(ChatFlowStep $step, string $language): array
    {
        $options = $step->options()->where('is_active', true)->orderBy('sort_order')->get();

        return [
            'id' => $step->id,
            'name' => $step->name,
            'message' => $this->localizedValue($step, 'message_' . $language),
            'options' => $options
                ->map(function (ChatFlowOption $option) use ($language) {
                    return [
                        'id' => $option->id,
                        'label' => $this->localizedValue($option, 'option_' . $language),
                        'action' => $option->action,
                    ];
                })
                ->values()
                ->all(),
        ];
    }

    private function conversationPayload(
        ChatConversation $conversation,
        string $language,
        ?int $limit = null,
        ?int $beforeId = null,
    ): array {
        if ($limit === null && request()->filled('limit')) {
            $limit = max(1, min(request()->integer('limit'), 50));
        }
        $startStep = $conversation->status->isChatFlow() ? $this->getStartStep($language) : null;
        $step = $conversation->status->isChatFlow() ? $conversation->currentStep ?? $startStep : null;

        $messagesQuery = ChatMessage::query()->with(['option.step.options', 'replyTo']);

        if ($conversation->channel === ChatConversationChannel::Staff) {
            $messagesQuery->where('conversation_id', $conversation->id);
        } else {
            $messagesQuery->whereIn(
                'conversation_id',
                ChatConversation::query()
                    ->select('id')
                    ->where('user_id', $conversation->user_id)
                    ->where('channel', $conversation->channel->value),
            );
        }

        if ($beforeId !== null) {
            $messagesQuery->where('id', '<', $beforeId);
        }

        $messagesQuery->orderByDesc('id');

        if ($limit !== null) {
            $messagesQuery->limit($limit + 1);
        }

        $messages = $messagesQuery->get();
        $hasMore = $limit !== null && $messages->count() > $limit;

        if ($hasMore) {
            $messages = $messages->take($limit);
        }

        $messages = $messages->reverse()->values();

        return array_merge($this->statePayload($conversation), [
            'step' => $step ? $this->buildStepPayload($step, $language) : null,
            'messages' => ChatMessageResource::collection($messages)->resolve(),
            'has_more' => $hasMore,
        ]);
    }

    private function statePayload(ChatConversation $conversation): array
    {
        $status = $conversation->status;
        $agent = $conversation->agent;

        return [
            'conversation_id' => $conversation->id,
            'channel' => $conversation->channel->value,
            'status' => $status->value,
            'agent' => $agent ? ['id' => $agent->id, 'username' => $agent->username] : null,
            'can_send_message' => $conversation->canSendMessage(),
            'can_select_option' => $status->isChatFlow(),
            'is_closed' => $status === ChatConversationStatus::Closed,
            'can_start_new_conversation' => $status === ChatConversationStatus::Closed,
            'unread_count' => $conversation
                ->messages()
                ->where('sender_type', ChatSenderType::Agent->value)
                ->where('is_read', false)
                ->whereNull('read_at')
                ->count(),
        ];
    }

    private function emptyConversationPayload(ChatConversationChannel $channel = ChatConversationChannel::Bot): array
    {
        return [
            'conversation_id' => null,
            'channel' => $channel->value,
            'status' => null,
            'agent' => null,
            'can_send_message' => false,
            'can_select_option' => false,
            'is_closed' => false,
            'can_start_new_conversation' => true,
            'unread_count' => 0,
            'step' => null,
            'messages' => [],
            'has_more' => false,
        ];
    }

    private function rejectForState(ChatConversation $conversation, MessageCode $code, string $message): never
    {
        $this->fail($code, 409, $message, [
            'data' => $this->statePayload($conversation),
        ]);
    }

    /** @param array<string, mixed> $extra */
    private function fail(MessageCode $code, int $status, string $message, array $extra = []): never
    {
        $flowCode = $extra['code'] ?? null;
        unset($extra['code']);

        $body = ApiMessage::attach(
            $code,
            array_merge(
                [
                    'success' => false,
                    'message' => $message,
                ],
                $extra,
            ),
        );

        if (is_string($flowCode)) {
            $body['message_code'] = $code->value;
            $body['code'] = $flowCode;
        }

        throw new HttpResponseException(response()->json($body, $status));
    }

    private function broadcastStatusChanged(
        ChatConversation $conversation,
        ?ChatConversationStatus $previousStatus,
    ): void {
        rescue(fn() => ChatConversationStatusChanged::dispatch($conversation, $previousStatus));
    }

    private function getStartStep(string $language): ChatFlowStep
    {
        $steps = ChatFlowStep::query()->where('is_start', true)->orderBy('id')->lockForUpdate()->limit(2)->get();

        if ($steps->count() !== 1) {
            $this->fail(
                MessageCode::ChatInvalidStart,
                409,
                __('support.chat_conversations.invalid_start_step_configuration', [], $language),
                ['code' => 'invalid_start_step_configuration'],
            );
        }

        return $steps->sole();
    }

    private function lockFlowSteps(): void
    {
        ChatFlowStep::query()->orderBy('id')->lockForUpdate()->get();
    }

    private function customer(Request $request): User
    {
        $user = $request->user();

        if (!($user instanceof User)) {
            $this->fail(MessageCode::ChatCustomersOnly, 403, MessageCode::ChatCustomersOnly->message());
        }

        return $user;
    }

    private function activeConversation(User $user, ChatConversationChannel $channel): ?ChatConversation
    {
        return $user->chatConversations()->where('channel', $channel->value)->active()->latest('id')->first();
    }

    private function findCustomerConversation(
        User $user,
        int $conversationId,
        ?ChatConversationChannel $channel = null,
    ): ChatConversation {
        $conversation = ChatConversation::query()->find($conversationId);

        if (!$conversation) {
            $this->fail(MessageCode::ChatNotFound, 404, MessageCode::ChatNotFound->message());
        }

        if ((int) $conversation->user_id !== (int) $user->id) {
            $this->fail(MessageCode::ChatForbidden, 403, MessageCode::ChatForbidden->message());
        }

        if ($channel !== null && $conversation->channel !== $channel) {
            $this->fail(MessageCode::ChatNotFound, 404, MessageCode::ChatNotFound->message());
        }

        return $conversation;
    }

    private function resolveLanguage(mixed $language): string
    {
        $normalized = strtolower((string) ($language ?? 'en'));

        if (!in_array($normalized, ['en', 'my', 'zh'], true)) {
            $this->fail(MessageCode::ChatLanguageInvalid, 422, MessageCode::ChatLanguageInvalid->message());
        }

        return $normalized;
    }

    private function localizedValue(object $model, string $field): ?string
    {
        return $model->{$field} ?? null;
    }
}
