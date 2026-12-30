<?php

namespace Tests\Feature;

use App\Enums\ChatConversationChannel;
use App\Enums\ChatConversationStatus;
use App\Enums\ChatFlowOptionAction;
use App\Events\ChatConversationStatusChanged;
use App\Events\ChatMessageCreated;
use App\Events\LiveChatRequested;
use App\Models\Admin;
use App\Models\ChatConversation;
use App\Models\ChatFlowOption;
use App\Models\ChatFlowStep;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatConversationLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private ChatFlowStep $startStep;

    private ChatFlowStep $secondStep;

    private ChatFlowOption $goToStepOption;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();

        $this->startStep = ChatFlowStep::query()->create([
            'name' => 'Main Menu',
            'message_en' => 'How can we help you?',
            'message_my' => 'Main menu (my)',
            'message_zh' => 'Main menu (zh)',
            'is_start' => true,
        ]);
        $this->secondStep = ChatFlowStep::query()->create([
            'name' => 'Internet',
            'message_en' => 'Tell us your issue.',
            'message_my' => 'Internet (my)',
            'message_zh' => 'Internet (zh)',
            'is_start' => false,
        ]);
        $this->goToStepOption = ChatFlowOption::query()->create([
            'step_id' => $this->startStep->id,
            'option_en' => 'Internet',
            'option_my' => 'Internet (my)',
            'option_zh' => 'Internet (zh)',
            'action' => ChatFlowOptionAction::GoToStep->value,
            'next_step_id' => $this->secondStep->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    public function test_start_creates_a_chat_flow_conversation_when_none_exists(): void
    {
        $user = User::factory()->create();

        $response = $this->customer($user)->postJson('/api/chat/start')
            ->assertOk()
            ->assertJsonPath('data.status', 'bot')
            ->assertJsonPath('data.step.id', $this->startStep->id)
            ->assertJsonPath('data.can_select_option', true)
            ->assertJsonPath('data.can_send_message', false)
            ->assertJsonPath('data.is_closed', false)
            ->assertJsonPath('data.can_start_new_conversation', false)
            ->assertJsonPath('data.messages.0.sender_type', 'system')
            ->assertJsonPath('data.messages.0.message', 'How can we help you?');

        $this->assertDatabaseCount('chat_conversations', 1);
        $this->assertDatabaseHas('chat_conversations', [
            'id' => $response->json('data.conversation_id'),
            'user_id' => $user->id,
            'status' => 'bot',
            'current_step_id' => $this->startStep->id,
            'agent_id' => null,
        ]);
    }

    public function test_start_returns_existing_active_conversation_without_resetting_it(): void
    {
        $user = User::factory()->create();

        foreach ([ChatConversationStatus::Bot, ChatConversationStatus::Open] as $status) {
            ChatConversation::query()->delete();
            $conversation = $this->conversation($user, $status, ['current_step_id' => $this->secondStep->id]);
            $channel = $conversation->channel;

            $this->customer($user)->postJson('/api/chat/start', ['channel' => $channel->value])
                ->assertOk()
                ->assertJsonPath('data.conversation_id', $conversation->id)
                ->assertJsonPath('data.status', $status->value);

            $this->assertSame(1, ChatConversation::query()->count());
            $this->assertSame($this->secondStep->id, $conversation->fresh()->current_step_id);
        }
    }

    public function test_repeated_start_requests_do_not_create_duplicate_active_conversations(): void
    {
        $user = User::factory()->create();

        $ids = collect(range(1, 5))->map(
            fn () => $this->customer($user)->postJson('/api/chat/start')->assertOk()->json('data.conversation_id'),
        );

        $this->assertCount(1, $ids->unique());
        $this->assertSame(1, $user->chatConversations()->active()->count());
        $this->assertSame(1, $user->chatConversations()->active()->first()->messages()->count());
    }

    public function test_current_returns_state_for_each_status_without_restarting_chat_flow(): void
    {
        $user = User::factory()->create();

        $this->customer($user)->getJson('/api/chat/current')
            ->assertOk()
            ->assertJsonPath('data.conversation_id', null)
            ->assertJsonPath('data.can_start_new_conversation', true);
        $this->assertDatabaseCount('chat_conversations', 0);

        $conversation = $this->conversation($user, ChatConversationStatus::Bot, ['current_step_id' => $this->secondStep->id]);
        $this->customer($user)->getJson('/api/chat/current')
            ->assertOk()
            ->assertJsonPath('data.status', 'bot')
            ->assertJsonPath('data.step.id', $this->secondStep->id);

        $conversation->update(['status' => ChatConversationStatus::Open]);
        $this->customer($user)->getJson('/api/chat/current')
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.step', null)
            ->assertJsonPath('data.can_select_option', false)
            ->assertJsonPath('data.can_send_message', true);

        $conversation->update(['status' => ChatConversationStatus::Open, 'agent_id' => Admin::factory()->create()->id]);
        $this->customer($user)->getJson('/api/chat/current')
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.step', null)
            ->assertJsonPath('data.can_send_message', true);

        $this->assertDatabaseCount('chat_conversations', 1);
    }

    public function test_customer_cannot_send_message_during_chat_flow(): void
    {
        $this->assertMessageRejected(ChatConversationStatus::Bot);
    }

    public function test_customer_can_send_message_during_live_chat(): void
    {
        Event::fake([ChatMessageCreated::class, LiveChatRequested::class]);
        $user = User::factory()->create();
        $conversation = $this->conversation($user, ChatConversationStatus::Open, ['agent_id' => Admin::factory()->create()->id]);

        $this->customer($user)->postJson('/api/chat/messages', [
            'conversation_id' => $conversation->id,
            'message' => 'Hello agent',
        ])
            ->assertCreated()
            ->assertJsonPath('data.conversation_id', $conversation->id)
            ->assertJsonPath('data.message.message', 'Hello agent')
            ->assertJsonPath('data.message.sender_type', 'customer')
            ->assertJsonMissingPath('data.message.client_message_id');

        $this->assertDatabaseHas('chat_messages', [
            'conversation_id' => $conversation->id,
            'sender_type' => 'customer',
            'message' => 'Hello agent',
        ]);
        Event::assertDispatched(ChatMessageCreated::class, fn ($event) => $event->message->message === 'Hello agent');
        Event::assertNotDispatched(LiveChatRequested::class);
    }

    public function test_customer_can_send_an_image_during_live_chat(): void
    {
        Event::fake([ChatMessageCreated::class]);
        Storage::fake('public');
        $user = User::factory()->create();
        $conversation = $this->conversation($user, ChatConversationStatus::Open);

        $response = $this->customer($user)->post('/api/chat/messages', [
            'conversation_id' => $conversation->id,
            'image' => UploadedFile::fake()->image('chat-image.png'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.message.message', null)
            ->assertJsonPath('data.message.sender_type', 'customer');

        $attachmentPath = $response->json('data.message.attachment_path');

        $this->assertStringStartsWith('chat/messages/', $attachmentPath);
        Storage::disk('public')->assertExists($attachmentPath);
        $this->assertDatabaseHas('chat_messages', [
            'conversation_id' => $conversation->id,
            'message' => null,
            'attachment_path' => $attachmentPath,
        ]);
        Event::assertDispatched(
            ChatMessageCreated::class,
            fn ($event) => $event->message->attachment_path === $attachmentPath,
        );
    }

    public function test_message_content_is_validated(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversation($user, ChatConversationStatus::Open);

        $this->customer($user)->postJson('/api/chat/messages', ['conversation_id' => $conversation->id, 'message' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('message');

        $this->customer($user)->postJson('/api/chat/messages', [
            'conversation_id' => $conversation->id,
            'message' => str_repeat('a', 2001),
        ])->assertUnprocessable();
    }

    public function test_each_customer_message_is_saved_without_a_client_message_id(): void
    {
        Event::fake([ChatMessageCreated::class]);
        $user = User::factory()->create();
        $conversation = $this->conversation($user, ChatConversationStatus::Open);
        $payload = ['conversation_id' => $conversation->id, 'message' => 'Hi'];

        $firstId = $this->customer($user)->postJson('/api/chat/messages', $payload)->assertCreated()->json('data.message.id');
        $secondId = $this->customer($user)->postJson('/api/chat/messages', $payload)->assertCreated()->json('data.message.id');

        $this->assertNotSame($firstId, $secondId);
        $this->assertSame(2, $conversation->messages()->count());
        Event::assertDispatchedTimes(ChatMessageCreated::class, 2);
    }

    public function test_customer_cannot_select_option_during_live_chat_with_agent(): void
    {
        $this->assertOptionRejected(ChatConversationStatus::Open);
    }

    public function test_option_must_belong_to_current_step(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversation($user, ChatConversationStatus::Bot, ['current_step_id' => $this->secondStep->id]);

        $this->customer($user)->postJson('/api/chat/select-option', [
            'conversation_id' => $conversation->id,
            'option_id' => $this->goToStepOption->id,
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'stale_chat_option')
            ->assertJsonPath('data.step.id', $this->secondStep->id);
    }

    public function test_option_selection_persists_and_broadcasts_customer_and_next_step_in_order(): void
    {
        Event::fake([ChatMessageCreated::class]);
        $user = User::factory()->create();
        $conversation = $this->conversation($user, ChatConversationStatus::Bot);

        $this->customer($user)->postJson('/api/chat/select-option', [
            'conversation_id' => $conversation->id,
            'option_id' => $this->goToStepOption->id,
            'language' => 'en',
        ])
            ->assertOk()
            ->assertJsonPath('data.messages.0.message', 'Internet')
            ->assertJsonPath('data.messages.0.sender_type', 'customer')
            ->assertJsonPath('data.messages.0.flow_options.0.label', 'Internet')
            ->assertJsonCount(1, 'data.messages.0.flow_options')
            ->assertJsonPath('data.messages.1.message', 'Tell us your issue.')
            ->assertJsonPath('data.messages.1.sender_type', 'system')
            ->assertJsonPath('data.step.id', $this->secondStep->id);

        $messages = Event::dispatched(ChatMessageCreated::class)
            ->map(fn (array $payload) => $payload[0]->message->message)
            ->all();

        $this->assertSame(['Internet', 'Tell us your issue.'], $messages);
        $this->assertSame(2, $conversation->messages()->count());
    }

    public function test_reopening_current_returns_all_flow_history_without_duplicate_start_message(): void
    {
        $user = User::factory()->create();
        $conversation = $this->customer($user)->postJson('/api/chat/start')
            ->assertOk()
            ->json('data.conversation_id');
        $this->customer($user)->postJson('/api/chat/select-option', [
            'conversation_id' => $conversation,
            'option_id' => $this->goToStepOption->id,
        ])->assertOk();

        $this->customer($user)->getJson('/api/chat/current')
            ->assertOk()
            ->assertJsonCount(3, 'data.messages')
            ->assertJsonPath('data.messages.0.message', 'How can we help you?')
            ->assertJsonPath('data.messages.1.message', 'Internet')
            ->assertJsonPath('data.messages.1.flow_options.0.label', 'Internet')
            ->assertJsonCount(1, 'data.messages.1.flow_options')
            ->assertJsonPath('data.messages.2.message', 'Tell us your issue.');
    }

    public function test_admin_accept_route_is_removed(): void
    {
        Event::fake([ChatConversationStatusChanged::class, ChatMessageCreated::class]);
        $admin = Admin::factory()->create();
        $conversation = $this->conversation(User::factory()->create(), ChatConversationStatus::Open);

        $this->actingAs($admin, 'web')
            ->post("/support/conversations/{$conversation->id}/accept")
            ->assertStatus(405);

        $this->assertSame(ChatConversationStatus::Open, $conversation->fresh()->status);
        $this->assertNull($conversation->fresh()->agent_id);
    }

    public function test_admin_can_reply_to_open_conversation(): void
    {
        $admin = Admin::factory()->create();
        $conversation = $this->conversation(User::factory()->create(), ChatConversationStatus::Open);

        $this->actingAs($admin, 'web')
            ->from('/support/conversations')
            ->post("/support/conversations/{$conversation->id}/messages", ['message' => 'Hi'])
            ->assertRedirect('/support/conversations');

        $this->assertSame(1, $conversation->messages()->count());
    }

    public function test_admin_reply_in_live_chat_is_broadcast(): void
    {
        Event::fake([ChatMessageCreated::class]);
        $admin = Admin::factory()->create();
        $conversation = $this->conversation(User::factory()->create(), ChatConversationStatus::Open, ['agent_id' => $admin->id]);

        $this->actingAs($admin, 'web')
            ->from('/support/conversations')
            ->post("/support/conversations/{$conversation->id}/messages", ['message' => 'How can I help?'])
            ->assertSessionHasNoErrors();

        Event::assertDispatched(
            ChatMessageCreated::class,
            fn ($event) => $event->message->message === 'How can I help?'
                && collect($event->broadcastOn())->contains(
                    fn ($channel) => $channel->name === 'private-App.Models.User.'.$conversation->user_id,
                ),
        );
    }

    public function test_customer_cannot_access_another_customers_conversation(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $bot = $this->conversation($owner, ChatConversationStatus::Bot);
        $live = $this->conversation(User::factory()->create(), ChatConversationStatus::Open);

        $this->customer($intruder)->getJson('/api/chat/current?conversation_id=' . $bot->id)->assertForbidden();

        $this->customer($intruder)->postJson('/api/chat/select-option', [
            'conversation_id' => $bot->id,
            'option_id' => $this->goToStepOption->id,
        ])->assertForbidden();

        $this->customer($intruder)->postJson('/api/chat/messages', [
            'conversation_id' => $live->id,
            'message' => 'Hijack',
        ])->assertForbidden();

        $this->customer($intruder)->postJson('/api/chat/start')
            ->assertOk()
            ->assertJsonPath('data.status', 'bot');

        $this->assertSame($this->startStep->id, $bot->fresh()->current_step_id);
        $this->assertSame(ChatConversationStatus::Bot, $bot->fresh()->status);
        $this->assertSame(0, $live->messages()->count());
        $this->assertSame(ChatConversationStatus::Open, $live->fresh()->status);
        $this->assertNotSame($bot->id, $intruder->chatConversations()->value('id'));
    }

    public function test_customer_can_only_subscribe_to_own_conversation_channel(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.options.host' => 'localhost',
        ]);
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $conversation = $this->conversation($owner, ChatConversationStatus::Open);
        $payload = ['socket_id' => '1234.5678', 'channel_name' => 'private-chat.conversation.' . $conversation->id];

        $this->customer($owner)->postJson('/api/broadcasting/auth', $payload)
            ->assertOk()
            ->assertJsonStructure(['auth']);

        $this->customer($intruder)->postJson('/api/broadcasting/auth', $payload)->assertForbidden();
    }

    private function assertMessageRejected(ChatConversationStatus $status): \Illuminate\Testing\TestResponse
    {
        Event::fake([ChatMessageCreated::class]);
        $user = User::factory()->create();
        $conversation = $this->conversation($user, $status);

        $response = $this->customer($user)->postJson('/api/chat/messages', [
            'conversation_id' => $conversation->id,
            'message' => 'Free text',
        ])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.status', $status->value)
            ->assertJsonPath('data.can_send_message', false);

        $this->assertSame(0, $conversation->messages()->count());
        $this->assertSame($status, $conversation->fresh()->status);
        Event::assertNotDispatched(ChatMessageCreated::class);

        return $response;
    }

    private function assertOptionRejected(ChatConversationStatus $status): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversation($user, $status);

        $this->customer($user)->postJson('/api/chat/select-option', [
            'conversation_id' => $conversation->id,
            'option_id' => $this->goToStepOption->id,
        ])
            ->assertStatus(409)
            ->assertJsonPath('data.status', $status->value)
            ->assertJsonPath('data.can_select_option', false);

        $conversation->refresh();
        $this->assertSame($status, $conversation->status);
        $this->assertSame($this->startStep->id, $conversation->current_step_id);
        $this->assertSame(0, $conversation->messages()->count());
        Http::assertSentCount(0);
    }

    private function conversation(User $user, ChatConversationStatus $status, array $attributes = []): ChatConversation
    {
        return ChatConversation::factory()->create(array_merge([
            'user_id' => $user->id,
            'agent_id' => null,
            'channel' => $status->isChatFlow()
                ? ChatConversationChannel::Bot
                : ChatConversationChannel::Staff,
            'current_step_id' => $this->startStep->id,
            'status' => $status,
        ], $attributes));
    }

    private function customer(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('chat')->plainTextToken);
    }
}
