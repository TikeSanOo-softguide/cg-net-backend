<?php

namespace Tests\Feature;

use App\Enums\ChatConversationChannel;
use App\Enums\ChatConversationStatus;
use App\Enums\ChatFlowOptionAction;
use App\Events\ChatMessageCreated;
use App\Events\ChatMessageReceiptsUpdated;
use App\Models\Admin;
use App\Models\ChatConversation;
use App\Models\ChatFlowOption;
use App\Models\ChatFlowStep;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatFlowApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_defaults_to_bot_and_staff_start_is_waiting_without_a_flow_step(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $startStep = $this->startStep();

        $botResponse = $this->withToken($user->createToken('chat')->plainTextToken)
            ->postJson('/api/chat/start', ['language' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.channel', 'bot')
            ->assertJsonPath('data.status', 'bot');

        $staffResponse = $this->withToken($user->createToken('chat')->plainTextToken)
            ->postJson('/api/chat/start', [
                'language' => 'en',
                'channel' => 'staff',
            ])
            ->assertOk()
            ->assertJsonPath('data.channel', 'staff')
            ->assertJsonPath('data.status', 'waiting_agent')
            ->assertJsonPath('data.step', null);

        $this->assertNotSame($botResponse->json('data.conversation_id'), $staffResponse->json('data.conversation_id'));
        $this->assertDatabaseHas('chat_conversations', [
            'id' => $botResponse->json('data.conversation_id'),
            'channel' => 'bot',
            'status' => 'bot',
            'current_step_id' => $startStep->id,
        ]);
        $this->assertDatabaseHas('chat_conversations', [
            'id' => $staffResponse->json('data.conversation_id'),
            'channel' => 'staff',
            'status' => 'waiting_agent',
            'current_step_id' => null,
        ]);
    }

    public function test_current_channel_filters_bot_and_staff_conversations(): void
    {
        $user = User::factory()->create();
        $this->startStep();

        $bot = ChatConversation::factory()->create([
            'user_id' => $user->id,
            'channel' => ChatConversationChannel::Bot,
            'status' => ChatConversationStatus::Bot,
            'current_step_id' => null,
            'agent_id' => null,
        ]);
        $staff = ChatConversation::factory()->create([
            'user_id' => $user->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::WaitingAgent,
            'current_step_id' => null,
            'agent_id' => null,
        ]);

        $this->withToken($user->createToken('chat')->plainTextToken)
            ->getJson('/api/chat/current')
            ->assertOk()
            ->assertJsonPath('data.conversation_id', $bot->id)
            ->assertJsonPath('data.channel', 'bot');

        $this->withToken($user->createToken('chat')->plainTextToken)
            ->getJson('/api/chat/current?channel=staff')
            ->assertOk()
            ->assertJsonPath('data.conversation_id', $staff->id)
            ->assertJsonPath('data.channel', 'staff');
    }

    public function test_current_allows_legacy_assigned_staff_open_conversations_to_send(): void
    {
        $user = User::factory()->create();
        $conversation = ChatConversation::factory()->create([
            'user_id' => $user->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::Open,
            'agent_id' => Admin::factory()->create()->id,
            'current_step_id' => null,
        ]);

        $this->withToken($user->createToken('chat')->plainTextToken)
            ->getJson('/api/chat/current?channel=staff')
            ->assertOk()
            ->assertJsonPath('data.conversation_id', $conversation->id)
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.can_send_message', true)
            ->assertJsonPath('data.is_closed', false)
            ->assertJsonPath('data.can_start_new_conversation', false);
    }

    public function test_current_staff_chat_includes_messages_from_previous_conversations(): void
    {
        $user = User::factory()->create();
        $oldConversation = ChatConversation::factory()->create([
            'user_id' => $user->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::Closed,
            'current_step_id' => null,
        ]);
        $oldMessage = $oldConversation->messages()->create([
            'sender_type' => 'customer',
            'message' => 'Question from the previous chat',
            'is_read' => true,
        ]);

        $currentConversation = ChatConversation::factory()->create([
            'user_id' => $user->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::WaitingAgent,
            'current_step_id' => null,
        ]);
        $currentMessage = $currentConversation->messages()->create([
            'sender_type' => 'system',
            'message' => 'A new support conversation has started.',
            'is_read' => true,
        ]);
        ChatConversation::factory()->create([
            'user_id' => User::factory()->create()->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::Closed,
            'current_step_id' => null,
        ])->messages()->create([
            'sender_type' => 'customer',
            'message' => 'Another customer message',
        ]);

        $token = $user->createToken('chat')->plainTextToken;
        $this->withToken($token)
            ->getJson('/api/chat/current?channel=staff&limit=1')
            ->assertOk()
            ->assertJsonPath('data.conversation_id', $currentConversation->id)
            ->assertJsonPath('data.messages.0.id', $currentMessage->id)
            ->assertJsonCount(1, 'data.messages')
            ->assertJsonPath('data.has_more', true);

        $this->withToken($token)
            ->getJson("/api/chat/current?channel=staff&limit=1&before_id={$currentMessage->id}")
            ->assertOk()
            ->assertJsonPath('data.messages.0.id', $oldMessage->id)
            ->assertJsonPath('data.has_more', false);

        $this->withToken($token)
            ->getJson('/api/chat/current?channel=staff&limit=10')
            ->assertOk()
            ->assertJsonPath('data.messages.0.id', $oldMessage->id)
            ->assertJsonPath('data.messages.1.id', $currentMessage->id)
            ->assertJsonCount(2, 'data.messages');
    }

    public function test_customer_chat_flow_requires_authentication(): void
    {
        $this->postJson('/api/chat/start')->assertUnauthorized();
        $this->getJson('/api/chat/current')->assertUnauthorized();
        $this->postJson('/api/chat/select-option')->assertUnauthorized();
        $this->postJson('/api/chat/navigate')->assertUnauthorized();
        $this->postJson('/api/chat/messages')->assertUnauthorized();
        $this->postJson('/api/chat/close')->assertUnauthorized();
    }

    public function test_customer_can_send_replies_and_update_read_receipts(): void
    {
        $user = User::factory()->create();
        $conversation = ChatConversation::factory()->create([
            'user_id' => $user->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::WithAgent,
            'current_step_id' => null,
        ]);
        $agentMessage = $conversation->messages()->create([
            'sender_type' => 'agent',
            'message' => 'How can we help?',
            'is_read' => false,
        ]);
        $agentMessageWithReceiptTimestamp = $conversation->messages()->create([
            'sender_type' => 'agent',
            'message' => 'Already has a receipt timestamp',
            'is_read' => false,
            'read_at' => now(),
        ]);
        $token = $user->createToken('chat')->plainTextToken;
        Event::fake([ChatMessageCreated::class, ChatMessageReceiptsUpdated::class]);

        $this->withToken($token)
            ->postJson('/api/chat/messages', [
                'conversation_id' => $conversation->id,
                'message' => 'I need help with my connection.',
                'reply_to_message_id' => $agentMessage->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.message.reply_to.id', $agentMessage->id)
            ->assertJsonPath('data.message.is_read', false);

        $this->withToken($token)
            ->getJson("/api/chat/current?conversation_id={$conversation->id}")
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('data.messages.0.is_read', false);

        $this->withToken($token)
            ->postJson("/api/chat/conversations/{$conversation->id}/read", [
                'last_read_message_id' => $agentMessage->id,
            ])
            ->assertOk()
            ->assertJsonPath('marked_read', 1);

        $this->assertTrue($agentMessage->fresh()->is_read);
        $this->assertNotNull($agentMessage->fresh()->read_at);
        $this->assertFalse($agentMessageWithReceiptTimestamp->fresh()->is_read);
        $this->withToken($token)
            ->getJson("/api/chat/current?conversation_id={$conversation->id}")
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0)
            ->assertJsonPath('data.messages.0.is_read', true)
            ->assertJsonPath('data.messages.0.read_at', $agentMessage->fresh()->read_at->toISOString());
        Event::assertDispatched(ChatMessageReceiptsUpdated::class);
    }

    public function test_customer_can_start_chat_flow_with_supported_language(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $startStep = $this->startStep();
        ChatFlowOption::query()->create([
            'step_id' => $startStep->id,
            'option_en' => 'Internet',
            'option_my' => 'အင်တာနက်',
            'option_zh' => '互联网',
            'action' => ChatFlowOptionAction::GoToStep->value,
            'next_step_id' => null,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $response = $this->withToken($user->createToken('chat')->plainTextToken)
            ->postJson('/api/chat/start', ['language' => 'en'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', ChatConversationStatus::Bot->value)
            ->assertJsonPath('data.can_select_option', true)
            ->assertJsonPath('data.can_send_message', false)
            ->assertJsonPath('data.step.message', 'How can we help you?')
            ->assertJsonPath('data.step.options.0.label', 'Internet')
            ->assertJsonPath('data.messages.0.sender_type', 'system')
            ->assertJsonPath('data.messages.0.message', 'How can we help you?');

        $this->assertDatabaseHas('chat_conversations', [
            'user_id' => $user->id,
            'current_step_id' => $startStep->id,
            'status' => ChatConversationStatus::Bot->value,
        ]);
        $this->assertDatabaseHas('chat_messages', [
            'conversation_id' => $response->json('data.conversation_id'),
            'sender_type' => 'system',
            'message' => 'How can we help you?',
        ]);
    }

    public function test_invalid_language_is_rejected(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $this->startStep();

        $this->withToken($user->createToken('chat')->plainTextToken)
            ->postJson('/api/chat/start', ['language' => 'fr'])
            ->assertStatus(422);
    }

    public function test_customer_can_select_a_go_to_step_option(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $startStep = $this->startStep();
        $nextStep = ChatFlowStep::query()->create([
            'name' => 'Internet',
            'message_en' => 'Tell us your issue.',
            'message_my' => 'သင့်ပြဿနာကို ပြောပါ။',
            'message_zh' => '告诉我们您的问题。',
            'is_start' => false,
        ]);
        $option = ChatFlowOption::query()->create([
            'step_id' => $startStep->id,
            'option_en' => 'Internet',
            'option_my' => 'အင်တာနက်',
            'option_zh' => '互联网',
            'action' => ChatFlowOptionAction::GoToStep->value,
            'next_step_id' => $nextStep->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $conversation = $user->chatConversations()->create([
            'current_step_id' => $startStep->id,
            'status' => ChatConversationStatus::Bot,
        ]);

        $this->withToken($user->createToken('chat')->plainTextToken)
            ->postJson('/api/chat/select-option', [
                'conversation_id' => $conversation->id,
                'option_id' => $option->id,
                'language' => 'en',
            ])
            ->assertOk()
            ->assertJsonPath('data.action', 'go_to_step')
            ->assertJsonPath('data.status', ChatConversationStatus::Bot->value)
            ->assertJsonPath('data.step.message', 'Tell us your issue.');

        $conversation->refresh();
        $this->assertSame($nextStep->id, $conversation->current_step_id);
    }

    public function test_option_from_a_different_current_step_is_rejected(): void
    {
        $user = User::factory()->create();
        $startStep = $this->startStep();
        $otherStep = ChatFlowStep::query()->create([
            'name' => 'Other step',
            'message_en' => 'Other',
            'message_my' => 'အခြား',
            'message_zh' => '其他',
        ]);
        $option = ChatFlowOption::query()->create([
            'step_id' => $otherStep->id,
            'option_en' => 'Other option',
            'option_my' => 'အခြား',
            'option_zh' => '其他',
            'action' => ChatFlowOptionAction::ReplyText->value,
            'reply_text_en' => 'Reply',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $conversation = $user->chatConversations()->create([
            'current_step_id' => $startStep->id,
            'status' => ChatConversationStatus::Bot,
        ]);

        $this->withToken($user->createToken('chat')->plainTextToken)
            ->postJson('/api/chat/select-option', [
                'conversation_id' => $conversation->id,
                'option_id' => $option->id,
                'language' => 'en',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'stale_chat_option');

        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_missing_current_step_recovers_to_configured_start_and_preserves_history(): void
    {
        $user = User::factory()->create();
        $startStep = $this->startStep();
        ChatFlowOption::query()->create([
            'step_id' => $startStep->id,
            'option_en' => 'Internet',
            'option_my' => 'အင်တာနက်',
            'option_zh' => '互联网',
            'action' => ChatFlowOptionAction::ReplyText->value,
            'reply_text_en' => 'Reply',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $conversation = $user->chatConversations()->create([
            'current_step_id' => null,
            'status' => ChatConversationStatus::Bot,
        ]);
        $first = $conversation->messages()->create([
            'sender_type' => 'system',
            'message' => 'Earlier prompt',
            'language' => 'en',
            'step_id' => $startStep->id,
            'is_read' => true,
        ]);
        $second = $conversation->messages()->create([
            'sender_type' => 'customer',
            'message' => 'Earlier answer',
            'language' => 'en',
            'step_id' => null,
            'is_read' => true,
        ]);

        $response = $this->withToken($user->createToken('chat')->plainTextToken)
            ->getJson("/api/chat/current?conversation_id={$conversation->id}&language=my")
            ->assertOk()
            ->assertJsonPath('data.conversation_id', $conversation->id)
            ->assertJsonPath('data.step.id', $startStep->id)
            ->assertJsonPath('data.step.message', $startStep->message_my)
            ->assertJsonCount(2, 'data.messages');

        $this->assertSame($conversation->id, $conversation->fresh()->id);
        $this->assertSame($startStep->id, $conversation->fresh()->current_step_id);
        $this->assertSame([$first->id, $second->id], collect($response->json('data.messages'))->pluck('id')->all());
    }

    public function test_stale_option_recovers_a_missing_current_step_before_rejecting_navigation(): void
    {
        $user = User::factory()->create();
        $startStep = $this->startStep();
        $option = ChatFlowOption::query()->create([
            'step_id' => $startStep->id,
            'option_en' => 'Old choice',
            'option_my' => 'အဟောင်း',
            'option_zh' => '旧选项',
            'action' => ChatFlowOptionAction::ReplyText->value,
            'reply_text_en' => 'Reply',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $conversation = $user->chatConversations()->create([
            'current_step_id' => null,
            'status' => ChatConversationStatus::Bot,
        ]);
        $history = $conversation->messages()->create([
            'sender_type' => 'customer',
            'message' => 'Earlier response',
            'language' => 'en',
            'step_id' => null,
            'is_read' => true,
        ]);

        $this->withToken($user->createToken('chat')->plainTextToken)
            ->postJson('/api/chat/select-option', [
                'conversation_id' => $conversation->id,
                'option_id' => $option->id,
                'language' => 'en',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'stale_chat_option')
            ->assertJsonPath('data.step.id', $startStep->id)
            ->assertJsonPath('data.messages.0.id', $history->id);

        $this->assertSame($startStep->id, $conversation->fresh()->current_step_id);
        $this->assertDatabaseCount('chat_messages', 1);
    }

    public function test_non_flow_conversations_cannot_select_flow_options(): void
    {
        $user = User::factory()->create();
        $startStep = $this->startStep();
        $option = ChatFlowOption::query()->create([
            'step_id' => $startStep->id,
            'option_en' => 'Reply',
            'option_my' => 'ပြန်စာ',
            'option_zh' => '回复',
            'action' => ChatFlowOptionAction::ReplyText->value,
            'reply_text_en' => 'Reply',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $conversation = $user->chatConversations()->create([
            'current_step_id' => $startStep->id,
            'status' => ChatConversationStatus::Bot,
        ]);
        $token = $user->createToken('chat')->plainTextToken;

        foreach (
            [ChatConversationStatus::WaitingAgent, ChatConversationStatus::Open, ChatConversationStatus::Closed]
            as $status
        ) {
            $conversation->update(['status' => $status]);
            $this->withToken($token)
                ->postJson('/api/chat/select-option', [
                    'conversation_id' => $conversation->id,
                    'option_id' => $option->id,
                    'language' => 'en',
                ])
                ->assertStatus(409)
                ->assertJsonPath('data.status', $status->value);
        }

        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_customer_can_return_to_the_configured_start_step_in_any_supported_language(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $startStep = $this->startStep();
        $nestedStep = ChatFlowStep::query()->create([
            'name' => 'Internet',
            'message_en' => 'Tell us your issue.',
            'message_my' => 'သင့်ပြဿနာကို ပြောပါ။',
            'message_zh' => '告诉我们您的问题。',
            'is_start' => false,
        ]);
        $startOption = ChatFlowOption::query()->create([
            'step_id' => $startStep->id,
            'option_en' => 'Internet',
            'option_my' => 'အင်တာနက်',
            'option_zh' => '互联网',
            'action' => ChatFlowOptionAction::GoToStep->value,
            'next_step_id' => $nestedStep->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        ChatFlowOption::query()->create([
            'step_id' => $nestedStep->id,
            'option_en' => 'Nested option',
            'option_my' => 'အဆင့်ခွဲ ရွေးချယ်မှု',
            'option_zh' => '嵌套选项',
            'action' => ChatFlowOptionAction::ReplyText->value,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $conversation = $user->chatConversations()->create([
            'current_step_id' => $nestedStep->id,
            'status' => ChatConversationStatus::Bot,
        ]);
        $conversation->messages()->create([
            'sender_type' => 'system',
            'message' => 'Previous start prompt',
            'language' => 'en',
            'step_id' => $startStep->id,
            'is_read' => true,
        ]);
        $conversation->messages()->create([
            'sender_type' => 'system',
            'message' => 'Nested prompt',
            'language' => 'en',
            'step_id' => $nestedStep->id,
            'is_read' => true,
        ]);
        $messageIds = $conversation->messages()->orderBy('id')->pluck('id')->all();
        $token = $user->createToken('chat')->plainTextToken;

        foreach (
            [
                'en' => ['How can we help you?', 'Internet'],
                'my' => ['မင်္ဂလာပါ၊ မင်္ဂလာနဲ့ဘာလုပ်ပေးနိုင်မလဲ။', 'အင်တာနက်'],
                'zh' => ['您好，我们能为您提供什么帮助？', '互联网'],
            ]
            as $language => [$message, $optionLabel]
        ) {
            $response = $this->withToken($token)
                ->postJson('/api/chat/navigate', [
                    'conversation_id' => $conversation->id,
                    'action' => 'main_menu',
                    'language' => $language,
                ])
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.conversation_id', $conversation->id)
                ->assertJsonPath('data.status', ChatConversationStatus::Bot->value)
                ->assertJsonPath('data.step.id', $startStep->id)
                ->assertJsonPath('data.step.message', $message)
                ->assertJsonPath('data.step.options.0.id', $startOption->id)
                ->assertJsonPath('data.step.options.0.label', $optionLabel)
                ->assertJsonCount(2, 'data.messages');

            $this->assertSame($messageIds, collect($response->json('data.messages'))->pluck('id')->all());
            $this->assertSame(2, $conversation->messages()->count());
            $this->assertSame($startStep->id, $conversation->fresh()->current_step_id);
        }
    }

    public function test_main_menu_navigation_is_rejected_outside_chat_flow(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $this->startStep();
        $nestedStep = ChatFlowStep::query()->create([
            'name' => 'Internet',
            'message_en' => 'Tell us your issue.',
            'message_my' => 'သင့်ပြဿနာကို ပြောပါ။',
            'message_zh' => '告诉我们您的问题。',
            'is_start' => false,
        ]);
        $conversation = $user->chatConversations()->create([
            'current_step_id' => $nestedStep->id,
            'status' => ChatConversationStatus::Bot,
        ]);
        $token = $user->createToken('chat')->plainTextToken;

        foreach (
            [ChatConversationStatus::WaitingAgent, ChatConversationStatus::Open, ChatConversationStatus::Closed]
            as $status
        ) {
            $conversation->update(['status' => $status]);

            $this->withToken($token)
                ->postJson('/api/chat/navigate', [
                    'conversation_id' => $conversation->id,
                    'action' => 'main_menu',
                    'language' => 'en',
                ])
                ->assertStatus(409)
                ->assertJsonPath('success', false)
                ->assertJsonPath('data.status', $status->value);

            $this->assertSame($nestedStep->id, $conversation->fresh()->current_step_id);
            $this->assertDatabaseCount('chat_messages', 0);
        }
    }

    public function test_main_menu_navigation_cannot_access_another_customers_conversation(): void
    {
        Http::fake();

        $owner = User::factory()->create();
        $otherCustomer = User::factory()->create();
        $this->startStep();
        $nestedStep = ChatFlowStep::query()->create([
            'name' => 'Internet',
            'message_en' => 'Tell us your issue.',
            'message_my' => 'သင့်ပြဿနာကို ပြောပါ။',
            'message_zh' => '告诉我们您的问题。',
            'is_start' => false,
        ]);
        $conversation = $owner->chatConversations()->create([
            'current_step_id' => $nestedStep->id,
            'status' => ChatConversationStatus::Bot,
        ]);

        $this->withToken($otherCustomer->createToken('chat')->plainTextToken)
            ->postJson('/api/chat/navigate', [
                'conversation_id' => $conversation->id,
                'action' => 'main_menu',
                'language' => 'en',
            ])
            ->assertForbidden();

        $this->assertSame($nestedStep->id, $conversation->fresh()->current_step_id);
        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_main_menu_navigation_requires_exactly_one_start_step(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $startStep = $this->startStep();
        $nestedStep = ChatFlowStep::query()->create([
            'name' => 'Internet',
            'message_en' => 'Tell us your issue.',
            'message_my' => 'သင့်ပြဿနာကို ပြောပါ။',
            'message_zh' => '告诉我们您的问题。',
            'is_start' => false,
        ]);
        $conversation = $user->chatConversations()->create([
            'current_step_id' => $nestedStep->id,
            'status' => ChatConversationStatus::Bot,
        ]);
        $token = $user->createToken('chat')->plainTextToken;
        $request = [
            'conversation_id' => $conversation->id,
            'action' => 'main_menu',
            'language' => 'en',
        ];

        $startStep->update(['is_start' => false]);
        $this->withToken($token)
            ->postJson('/api/chat/navigate', $request)
            ->assertStatus(409)
            ->assertJsonPath('code', 'invalid_start_step_configuration');

        $startStep->update(['is_start' => true]);
        try {
            ChatFlowStep::query()->create([
                'name' => 'Duplicate Main Menu',
                'message_en' => 'Another start',
                'message_my' => 'နောက်ထပ်စတင်ချက်',
                'message_zh' => '另一个起始步骤',
                'is_start' => true,
            ]);
            $this->fail('A second start step should violate the unique index.');
        } catch (QueryException) {
            $this->assertSame(1, ChatFlowStep::query()->where('is_start', true)->count());
        }

        $this->assertSame($nestedStep->id, $conversation->fresh()->current_step_id);
        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_history_messages_keep_step_options_for_each_chat_flow_step(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $startStep = $this->startStep();
        $nextStep = ChatFlowStep::query()->create([
            'name' => 'Issue',
            'message_en' => 'Please select your issue.',
            'message_my' => 'သင့်ပြဿနာကို ရွေးပါ။',
            'message_zh' => '请选择您的问题。',
            'is_start' => false,
        ]);
        $firstOption = ChatFlowOption::query()->create([
            'step_id' => $startStep->id,
            'option_en' => 'Internet',
            'option_my' => 'အင်တာနက်',
            'option_zh' => '互联网',
            'action' => ChatFlowOptionAction::GoToStep->value,
            'next_step_id' => $nextStep->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $issueOption = ChatFlowOption::query()->create([
            'step_id' => $nextStep->id,
            'option_en' => 'Connection',
            'option_my' => 'အဆက်ပြတ်',
            'option_zh' => '连接',
            'action' => ChatFlowOptionAction::ReplyText->value,
            'reply_text_en' => 'We will check your connection.',
            'reply_text_my' => 'ကျွန်ုပ်တို့ ချိတ်ဆက်မှုကို စစ်ဆေးပေးမည်။',
            'reply_text_zh' => '我们会检查您的连接。',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $conversation = $user->chatConversations()->create([
            'current_step_id' => $startStep->id,
            'status' => ChatConversationStatus::Bot,
        ]);

        $this->withToken($user->createToken('chat')->plainTextToken)
            ->postJson('/api/chat/start', ['language' => 'en'])
            ->assertOk();

        $this->withToken($user->createToken('chat')->plainTextToken)
            ->postJson('/api/chat/select-option', [
                'conversation_id' => $conversation->id,
                'option_id' => $firstOption->id,
                'language' => 'en',
            ])
            ->assertOk();

        $this->withToken($user->createToken('chat')->plainTextToken)
            ->getJson('/api/chat/current?conversation_id=' . $conversation->id . '&language=my')
            ->assertOk()
            ->assertJsonPath('data.messages.0.flow_options.0.label', 'Internet')
            ->assertJsonPath('data.messages.1.selected_option.label', 'Internet')
            ->assertJsonPath('data.messages.1.flow_options.0.label', 'Internet')
            ->assertJsonPath('data.messages.2.step.message', 'Please select your issue.')
            ->assertJsonPath('data.messages.2.flow_options.0.label', 'Connection')
            ->assertJsonPath('data.step.message', 'သင့်ပြဿနာကို ရွေးပါ။')
            ->assertJsonPath('data.step.options.0.label', 'အဆက်ပြတ်');

        $response = $this->withToken($user->createToken('chat')->plainTextToken)
            ->postJson('/api/chat/select-option', [
                'conversation_id' => $conversation->id,
                'option_id' => $issueOption->id,
                'language' => 'my',
            ])
            ->assertOk();

        $messages = collect($response->json('data.messages'));
        $firstSelection = $messages->first(
            fn(array $message) => $message['sender_type'] === 'customer' && $message['option_id'] === $firstOption->id,
        );
        $nextStepPrompt = $messages->first(
            fn(array $message) => $message['sender_type'] === 'system' && $message['option_id'] === $firstOption->id,
        );
        $issueSelection = $messages->first(
            fn(array $message) => $message['sender_type'] === 'customer' && $message['option_id'] === $issueOption->id,
        );
        $issueReply = $messages->first(
            fn(array $message) => $message['sender_type'] === 'system' && $message['option_id'] === $issueOption->id,
        );

        $this->assertNotNull($firstSelection);
        $this->assertSame('Internet', $firstSelection['selected_option']['label']);
        $this->assertSame('Internet', $firstSelection['flow_options'][0]['label']);
        $this->assertNotNull($nextStepPrompt);
        $this->assertSame('Connection', $nextStepPrompt['flow_options'][0]['label']);
        $this->assertNotNull($issueSelection);
        $this->assertSame('အဆက်ပြတ်', $issueSelection['selected_option']['label']);
        $this->assertNotNull($issueReply);
        $this->assertSame('ကျွန်ုပ်တို့ ချိတ်ဆက်မှုကို စစ်ဆေးပေးမည်။', $issueReply['message']);
    }

    public function test_customer_can_select_a_reply_text_option(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $startStep = $this->startStep();
        $option = ChatFlowOption::query()->create([
            'step_id' => $startStep->id,
            'option_en' => 'Business',
            'option_my' => 'စီးပွားရေး',
            'option_zh' => '商业',
            'action' => ChatFlowOptionAction::ReplyText->value,
            'reply_text_en' => 'Please contact our business team.',
            'reply_text_my' => 'ကျွန်ုပ်တို့၏စီးပွားရေးအဖွဲ့နှင့်ဆက်သွယ်ပါ။',
            'reply_text_zh' => '请联系我们的商务团队。',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $conversation = $user->chatConversations()->create([
            'current_step_id' => $startStep->id,
            'status' => ChatConversationStatus::Bot,
        ]);

        $this->withToken($user->createToken('chat')->plainTextToken)
            ->postJson('/api/chat/select-option', [
                'conversation_id' => $conversation->id,
                'option_id' => $option->id,
                'language' => 'zh',
            ])
            ->assertOk()
            ->assertJsonPath('data.action', 'reply_text')
            ->assertJsonPath('data.reply', '请联系我们的商务团队。');
    }

    public function test_go_to_url_only_returns_the_url_without_replying_or_changing_the_step(): void
    {
        $user = User::factory()->create();
        $startStep = $this->startStep();
        $option = ChatFlowOption::query()->create([
            'step_id' => $startStep->id,
            'option_en' => 'Visit our website',
            'option_my' => 'ကျွန်ုပ်တို့၏ဝဘ်ဆိုက်သို့ ဝင်ရောက်ပါ',
            'option_zh' => '访问我们的网站',
            'action' => ChatFlowOptionAction::GoToUrl->value,
            'url' => 'https://example.com/support',
            'reply_text_en' => 'This reply must not be shown.',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $token = $user->createToken('chat')->plainTextToken;
        $conversationId = $this->withToken($token)
            ->postJson('/api/chat/start', ['language' => 'en'])
            ->assertOk()
            ->json('data.conversation_id');

        Event::fake([ChatMessageCreated::class]);

        $this->withToken($token)
            ->postJson('/api/chat/select-option', [
                'conversation_id' => $conversationId,
                'option_id' => $option->id,
                'language' => 'en',
            ])
            ->assertOk()
            ->assertJsonPath('data.action', ChatFlowOptionAction::GoToUrl->value)
            ->assertJsonPath('data.url', 'https://example.com/support')
            ->assertJsonMissingPath('data.reply')
            ->assertJsonMissingPath('data.message');

        $this->assertDatabaseHas('chat_conversations', [
            'id' => $conversationId,
            'current_step_id' => $startStep->id,
        ]);
        $this->assertDatabaseCount('chat_messages', 1);
        $this->assertDatabaseHas('chat_messages', [
            'conversation_id' => $conversationId,
            'sender_type' => 'system',
            'message' => $startStep->message_en,
        ]);
        Event::assertNotDispatched(ChatMessageCreated::class);

        $this->withToken($token)
            ->postJson('/api/chat/select-option', [
                'conversation_id' => $conversationId,
                'option_id' => $option->id,
                'language' => 'en',
            ])
            ->assertOk()
            ->assertJsonPath('data.action', ChatFlowOptionAction::GoToUrl->value)
            ->assertJsonPath('data.url', 'https://example.com/support');

        $this->withToken($token)
            ->getJson('/api/chat/current?conversation_id=' . $conversationId . '&language=en')
            ->assertOk()
            ->assertJsonCount(1, 'data.messages')
            ->assertJsonPath('data.step.id', $startStep->id);

        $this->assertDatabaseCount('chat_messages', 1);
    }

    public function test_waiting_conversation_rejects_chat_flow_option(): void
    {
        $user = User::factory()->create();
        $startStep = $this->startStep();
        $option = ChatFlowOption::query()->create([
            'step_id' => $startStep->id,
            'option_en' => 'Continue',
            'option_my' => 'ဆက်ရန်',
            'option_zh' => '继续',
            'action' => ChatFlowOptionAction::ReplyText->value,
            'reply_text_en' => 'Continue the conversation.',
            'reply_text_my' => 'စကားဝိုင်းကို ဆက်ပါ။',
            'reply_text_zh' => '继续对话。',
            'is_active' => true,
        ]);

        $conversation = $user->chatConversations()->create([
            'channel' => ChatConversationChannel::Staff,
            'current_step_id' => $startStep->id,
            'status' => ChatConversationStatus::WaitingAgent,
        ]);

        $this->withToken($user->createToken('chat')->plainTextToken)
            ->postJson('/api/chat/select-option', [
                'conversation_id' => $conversation->id,
                'option_id' => $option->id,
                'language' => 'en',
            ])
            ->assertStatus(409)
            ->assertJsonPath('data.status', 'waiting_agent');
    }

    public function test_removed_flow_actions_are_rejected_without_recording_messages(): void
    {
        $user = User::factory()->create();
        $startStep = $this->startStep();
        $conversation = $user->chatConversations()->create([
            'channel' => ChatConversationChannel::Bot,
            'current_step_id' => $startStep->id,
            'status' => ChatConversationStatus::Bot,
        ]);
        $token = $user->createToken('chat')->plainTextToken;

        DB::statement('PRAGMA ignore_check_constraints = ON');

        try {
            foreach (['transfer_agent', 'close_chat'] as $action) {
                $option = ChatFlowOption::query()->create([
                    'step_id' => $startStep->id,
                    'option_en' => 'Removed action',
                    'option_my' => 'ဖယ်ရှားထားသော လုပ်ဆောင်ချက်',
                    'option_zh' => '已移除的操作',
                    'action' => $action,
                    'is_active' => true,
                ]);

                $this->withToken($token)
                    ->postJson('/api/chat/select-option', [
                        'conversation_id' => $conversation->id,
                        'option_id' => $option->id,
                    ])
                    ->assertStatus(409)
                    ->assertJsonPath('code', 'stale_chat_option');
            }
        } finally {
            DB::statement('PRAGMA ignore_check_constraints = OFF');
        }

        $this->assertDatabaseCount('chat_messages', 0);
    }

    private function startStep(): ChatFlowStep
    {
        return ChatFlowStep::query()->create([
            'name' => 'Main Menu',
            'message_en' => 'How can we help you?',
            'message_my' => 'မင်္ဂလာပါ၊ မင်္ဂလာနဲ့ဘာလုပ်ပေးနိုင်မလဲ။',
            'message_zh' => '您好，我们能为您提供什么帮助？',
            'is_start' => true,
        ]);
    }
}
