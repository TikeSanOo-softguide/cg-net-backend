<?php

namespace Tests\Feature;

use App\Enums\ChatConversationChannel;
use App\Enums\ChatConversationStatus;
use App\Enums\ChatFlowOptionAction;
use App\Events\ChatConversationStarted;
use App\Events\ChatConversationStatusChanged;
use App\Events\ChatMessageCreated;
use App\Events\ChatMessageReceiptsUpdated;
use App\Models\Admin;
use App\Models\AdminNotification;
use App\Models\ChatConversation;
use App\Models\ChatFlowOption;
use App\Models\ChatFlowStep;
use App\Models\User;
use App\Notifications\ChatMessageNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ChatConversationSupportTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_conversation_page_loads_current_step_options(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create();
        $step = ChatFlowStep::query()->create([
            'name' => 'Main Menu',
            'message_en' => 'How can we help?',
            'message_my' => 'မည်သို့ကူညီရမလဲ။',
            'message_zh' => '我们能如何帮助您？',
            'is_start' => true,
        ]);
        ChatFlowOption::query()->create([
            'step_id' => $step->id,
            'option_en' => 'Internet',
            'option_my' => 'အင်တာနက်',
            'option_zh' => '互联网',
            'action' => ChatFlowOptionAction::GoToStep->value,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $conversation = ChatConversation::query()->create([
            'user_id' => $user->id,
            'channel' => ChatConversationChannel::Bot,
            'current_step_id' => $step->id,
            'status' => ChatConversationStatus::Bot,
        ]);

        $this->actingAs($admin, 'web')
            ->get('/support/conversations?status=bot&conversation=' . $conversation->id)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->component('Support/chatConversations/Index')
                    ->where('selectedConversation.current_step.options.0.option_en', 'Internet'),
            );
    }

    public function test_chat_message_push_payload_includes_the_conversation_route(): void
    {
        $user = User::factory()->make(['lang' => 'en']);

        foreach (ChatConversationChannel::cases() as $channel) {
            $notification = new ChatMessageNotification(
                conversationId: 42,
                messageId: 101,
                channel: $channel,
                status: 'open',
                message: 'A new chat message',
            );
            $payload = $notification->toFcm($user)->toArray();

            $this->assertSame((string) 42, $payload['data']['conversation_id']);
            $this->assertSame($channel->value, $payload['data']['channel']);
            $this->assertSame($payload['data'], $payload['webpush']['notification']['data']);
        }
    }

    public function test_opening_chat_directly_marks_its_notification_read_for_current_admin_only(): void
    {
        RolePermissionSeeder::sync();
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['notifications.view', 'support.menu', 'support.view']);
        $otherAdmin = Admin::factory()->create();
        $otherAdmin->givePermissionTo(['notifications.view', 'support.menu', 'support.view']);
        $user = User::factory()->create();
        $conversation = ChatConversation::query()->create([
            'user_id' => $user->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::WaitingAgent,
        ]);
        $notification = AdminNotification::query()->create([
            'type' => 'request',
            'title' => 'Live Chat Requested',
            'body' => 'A customer is requesting to chat with a staff member.',
            'reference_type' => 'chat_conversation',
            'reference_id' => $conversation->id,
        ]);
        $notification->admins()->attach([
            $admin->id => ['is_read' => false],
            $otherAdmin->id => ['is_read' => false],
        ]);

        $this->actingAs($admin, 'web')
            ->get('/support/conversations?conversation=' . $conversation->id)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('selectedConversation.notification_unread', true)
                    ->where('selectedConversation.notification_reference_id', $conversation->id),
            );

        $this->assertDatabaseHas('admin_notification_recipients', [
            'admin_notification_id' => $notification->id,
            'admin_id' => $admin->id,
            'is_read' => false,
        ]);

        $this->actingAs($admin, 'web')
            ->putJson("/dashboard/notifications/reference/chat_conversation/{$conversation->id}/read")
            ->assertOk()
            ->assertJsonPath('marked_read', 1);

        $this->assertDatabaseHas('admin_notification_recipients', [
            'admin_notification_id' => $notification->id,
            'admin_id' => $admin->id,
            'is_read' => true,
        ]);
        $this->assertDatabaseHas('admin_notification_recipients', [
            'admin_notification_id' => $notification->id,
            'admin_id' => $otherAdmin->id,
            'is_read' => false,
            'read_at' => null,
        ]);
    }

    public function test_support_groups_a_customers_conversation_records_under_the_latest_status(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create();
        $closedConversation = ChatConversation::query()->create([
            'user_id' => $user->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::Closed,
        ]);
        $closedMessage = $closedConversation->messages()->create([
            'sender_type' => 'customer',
            'message' => 'Message from the closed conversation',
            'is_read' => false,
        ]);
        $currentConversation = ChatConversation::query()->create([
            'user_id' => $user->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::Open,
            'agent_id' => $admin->id,
        ]);
        $currentConversation->messages()->create([
            'sender_type' => 'agent',
            'message' => 'Current conversation reply',
            'is_read' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->get('/support/conversations')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->component('Support/chatConversations/Index')
                    ->has('conversations', 1)
                    ->where('conversations.0.id', $currentConversation->id)
                    ->where('conversations.0.status', ChatConversationStatus::Open->value)
                    ->where('conversations.0.unread_count', 0)
                    ->where('totalConversationCount', 1)
                    ->where('selectedConversation.id', $currentConversation->id)
                    ->has('selectedConversation.messages', 2)
                    ->where('selectedConversation.messages.0.id', $closedMessage->id)
                    ->where('selectedConversation.messages.0.message', 'Message from the closed conversation')
                    ->where('selectedConversation.messages.1.message', 'Current conversation reply'),
            );

        $this->assertDatabaseHas('chat_messages', [
            'id' => $closedMessage->id,
            'is_read' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->get('/support/conversations?status=closed')
            ->assertInertia(fn(Assert $page) => $page->has('conversations', 0)->where('totalConversationCount', 1));
    }

    public function test_support_keeps_bot_and_staff_conversations_in_separate_filters_and_histories(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create();
        $botConversation = ChatConversation::query()->create([
            'user_id' => $user->id,
            'channel' => ChatConversationChannel::Bot,
            'status' => ChatConversationStatus::Bot,
        ]);
        $botMessage = $botConversation->messages()->create([
            'sender_type' => 'customer',
            'message' => 'Bot-only history',
            'is_read' => false,
        ]);
        $staffConversation = ChatConversation::query()->create([
            'user_id' => $user->id,
            'agent_id' => $admin->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::Open,
        ]);
        $staffConversation->messages()->create([
            'sender_type' => 'customer',
            'message' => 'Staff-only history',
            'is_read' => false,
        ]);

        $this->actingAs($admin, 'web')
            ->get('/support/conversations')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->has('conversations', 1)
                    ->where('conversations.0.id', $staffConversation->id)
                    ->where('conversations.0.channel', ChatConversationChannel::Staff->value)
                    ->where('selectedConversation.id', $staffConversation->id)
                    ->has('selectedConversation.messages', 1)
                    ->where('selectedConversation.messages.0.message', 'Staff-only history')
                    ->where('totalConversationCount', 1),
            );

        $this->assertDatabaseHas('chat_messages', [
            'id' => $botMessage->id,
            'is_read' => false,
        ]);

        $this->actingAs($admin, 'web')
            ->get('/support/conversations?status=bot')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->has('conversations', 1)
                    ->where('conversations.0.id', $botConversation->id)
                    ->where('conversations.0.channel', ChatConversationChannel::Bot->value)
                    ->where('selectedConversation.id', $botConversation->id)
                    ->has('selectedConversation.messages', 1)
                    ->where('selectedConversation.messages.0.message', 'Bot-only history')
                    ->where('totalConversationCount', 1),
            );
    }

    public function test_unread_filter_includes_latest_conversation_with_unread_customer_history(): void
    {
        $admin = $this->supportAdmin();
        $unreadCustomer = User::factory()->create();
        $oldConversation = ChatConversation::query()->create([
            'user_id' => $unreadCustomer->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::Closed,
        ]);
        $oldConversation->messages()->create([
            'sender_type' => 'customer',
            'message' => 'An unread message from an older conversation',
            'is_read' => false,
        ]);
        $latestConversation = ChatConversation::query()->create([
            'user_id' => $unreadCustomer->id,
            'channel' => ChatConversationChannel::Staff,
            'agent_id' => $admin->id,
            'status' => ChatConversationStatus::Open,
        ]);

        $readCustomer = User::factory()->create();
        $readConversation = ChatConversation::query()->create([
            'user_id' => $readCustomer->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::Open,
        ]);
        $readConversation->messages()->create([
            'sender_type' => 'customer',
            'message' => 'A read message',
            'is_read' => true,
        ]);
        $readConversation->messages()->create([
            'sender_type' => 'customer',
            'message' => 'Already has a receipt timestamp',
            'is_read' => false,
            'read_at' => now(),
        ]);

        $this->actingAs($admin, 'web')
            ->get('/support/conversations?status=unread')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->has('conversations', 1)
                    ->where('conversations.0.id', $latestConversation->id),
            );
    }

    public function test_support_can_search_for_customers_to_start_a_chat(): void
    {
        $admin = $this->supportAdmin();
        $customer = User::factory()->create([
            'name' => 'Chat Search Customer',
            'phone' => '09912345678',
        ]);
        $internationalCustomer = User::factory()->create([
            'name' => 'International Search Customer',
            'phone' => '959441234567',
        ]);
        DB::table('users')
            ->where('id', $internationalCustomer->id)
            ->update(['phone' => '+959441234567']);

        $this->actingAs($admin, 'web')
            ->getJson('/support/conversations/customers/search?search=099123')
            ->assertOk()
            ->assertJsonPath('customers.0.id', $customer->id)
            ->assertJsonPath('customers.0.name', $customer->name)
            ->assertJsonPath('customers.0.phone', $customer->phone);

        $this->actingAs($admin, 'web')
            ->getJson('/support/conversations/customers/search?search=')
            ->assertOk()
            ->assertJsonPath('customers.0.id', $customer->id);

        $this->actingAs($admin, 'web')
            ->getJson('/support/conversations/customers/search?search=0944123')
            ->assertOk()
            ->assertJsonPath('customers.0.id', $internationalCustomer->id)
            ->assertJsonPath('customers.0.phone', '+959441234567');
    }

    public function test_selecting_a_customer_starts_a_chat_without_sending_a_message(): void
    {
        $admin = $this->supportAdmin();
        $customer = User::factory()->create();
        Event::fake([ChatConversationStatusChanged::class]);

        $response = $this->actingAs($admin, 'web')->post('/support/conversations', [
            'customer_id' => $customer->id,
        ]);

        $conversation = ChatConversation::query()->where('user_id', $customer->id)->firstOrFail();
        $this->assertSame(ChatConversationChannel::Staff, $conversation->channel);

        $response->assertRedirect(
            route('support.conversations.chat-conversations.index', [
                'conversation' => $conversation->id,
            ]),
        );
        $this->assertSame(ChatConversationStatus::WithAgent, $conversation->status);
        $this->assertSame($admin->id, $conversation->agent_id);
        $this->assertDatabaseCount('chat_messages', 0);
        Event::assertDispatched(
            ChatConversationStatusChanged::class,
            fn(ChatConversationStatusChanged $event) => $event->conversation->is($conversation) &&
                $event->previousStatus === null,
        );
    }

    public function test_support_claims_an_existing_waiting_conversation_when_starting_a_chat(): void
    {
        $admin = $this->supportAdmin();
        $customer = User::factory()->create();
        $conversation = ChatConversation::query()->create([
            'user_id' => $customer->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::WaitingAgent,
        ]);
        Event::fake([ChatConversationStatusChanged::class]);

        $this->actingAs($admin, 'web')
            ->post('/support/conversations', [
                'customer_id' => $customer->id,
            ])
            ->assertRedirect(
                route('support.conversations.chat-conversations.index', [
                    'conversation' => $conversation->id,
                ]),
            );

        $this->assertSame(1, ChatConversation::query()->where('user_id', $customer->id)->count());
        $this->assertSame(ChatConversationStatus::WithAgent, $conversation->fresh()->status);
        $this->assertSame($admin->id, $conversation->fresh()->agent_id);
        Event::assertDispatched(
            ChatConversationStatusChanged::class,
            fn(ChatConversationStatusChanged $event) => $event->previousStatus === ChatConversationStatus::WaitingAgent,
        );
        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_admin_starts_and_messages_a_new_staff_conversation_after_a_closed_one(): void
    {
        $admin = $this->supportAdmin();
        $customer = User::factory()->create();
        $closedConversation = ChatConversation::query()->create([
            'user_id' => $customer->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::Closed,
        ]);
        $closedConversation->messages()->create([
            'sender_type' => 'agent',
            'message' => 'Closed history',
            'is_read' => true,
        ]);
        $customer->deviceTokens()->create(['token' => 'chat-message-device-token']);
        $this->actingAs($admin, 'web')
            ->post('/support/conversations', ['customer_id' => $customer->id])
            ->assertRedirect();

        $newConversation = ChatConversation::query()
            ->where('user_id', $customer->id)
            ->where('channel', ChatConversationChannel::Staff->value)
            ->latest('id')
            ->firstOrFail();
        $this->assertNotSame($closedConversation->id, $newConversation->id);
        $this->assertSame(ChatConversationStatus::WithAgent, $newConversation->status);
        $this->assertSame($admin->id, $newConversation->agent_id);
        $this->assertSame(ChatConversationStatus::Closed, $closedConversation->fresh()->status);

        $botStep = ChatFlowStep::query()->create([
            'name' => 'Main Menu',
            'message_en' => 'How can we help?',
            'message_my' => 'မည်သို့ကူညီရမလဲ။',
            'message_zh' => '我们能如何帮助？',
            'is_start' => true,
        ]);
        $botConversation = ChatConversation::query()->create([
            'user_id' => $customer->id,
            'channel' => ChatConversationChannel::Bot,
            'current_step_id' => $botStep->id,
            'status' => ChatConversationStatus::Bot,
        ]);

        Event::fake([ChatConversationStarted::class, ChatMessageCreated::class]);
        Notification::fake();

        $this->actingAs($admin, 'web')
            ->post("/support/conversations/{$newConversation->id}/messages", [
                'message' => 'A new message from support',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('chat_messages', [
            'conversation_id' => $newConversation->id,
            'sender_type' => 'agent',
            'message' => 'A new message from support',
            'is_read' => false,
        ]);

        Event::assertDispatched(
            ChatConversationStarted::class,
            fn(ChatConversationStarted $event) => $event->conversation->is($newConversation) &&
                $event->broadcastWith() === [
                    'channel' => 'staff',
                    'conversation_id' => $newConversation->id,
                    'status' => 'with_agent',
                ] &&
                $event->broadcastOn()[0]->name === 'private-App.Models.User.' . $customer->id,
        );
        Event::assertDispatched(
            ChatMessageCreated::class,
            fn(ChatMessageCreated $event) => $event->broadcastWith()['channel'] === 'staff' &&
                $event->broadcastWith()['conversation_id'] === $newConversation->id &&
                $event->broadcastWith()['status'] === 'with_agent' &&
                collect($event->broadcastOn())->contains(
                    fn($channel) => $channel->name === 'private-App.Models.User.' . $customer->id,
                ),
        );
        Notification::assertSentTo(
            $customer,
            ChatMessageNotification::class,
            function (ChatMessageNotification $notification) use ($customer, $newConversation): bool {
                $payload = $notification->toFcm($customer)->toArray();

                return $notification->channel === ChatConversationChannel::Staff &&
                    $payload['data']['conversation_id'] === (string) $newConversation->id &&
                    $payload['data']['channel'] === ChatConversationChannel::Staff->value &&
                    $payload['webpush']['notification']['data'] === $payload['data'];
            },
        );

        $chatToken = $customer->createToken('chat')->plainTextToken;
        $this->actingAsGuest('web');

        $this->withToken($chatToken)
            ->getJson('/api/chat/current?channel=staff')
            ->assertOk()
            ->assertJsonPath('data.conversation_id', $newConversation->id)
            ->assertJsonPath('data.status', 'with_agent')
            ->assertJsonPath('data.can_send_message', true)
            ->assertJsonPath('data.is_closed', false)
            ->assertJsonPath('data.can_start_new_conversation', false)
            ->assertJsonCount(2, 'data.messages')
            ->assertJsonPath('data.messages.0.message', 'Closed history')
            ->assertJsonPath('data.messages.1.message', 'A new message from support');

        $this->withToken($chatToken)
            ->getJson('/api/chat/current?channel=bot')
            ->assertOk()
            ->assertJsonPath('data.conversation_id', $botConversation->id)
            ->assertJsonPath('data.channel', 'bot')
            ->assertJsonPath('data.status', 'bot');
    }

    public function test_admin_can_reply_and_opening_a_conversation_updates_receipts(): void
    {
        $admin = $this->supportAdmin();
        $customer = User::factory()->create();
        $conversation = ChatConversation::query()->create([
            'user_id' => $customer->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::WithAgent,
            'agent_id' => $admin->id,
        ]);
        $customerMessage = $conversation->messages()->create([
            'sender_type' => 'customer',
            'message' => 'I need help.',
            'is_read' => false,
        ]);
        $replyTarget = $conversation->messages()->create([
            'sender_type' => 'agent',
            'message' => 'How can I help?',
            'is_read' => false,
        ]);
        Event::fake([ChatMessageCreated::class, ChatMessageReceiptsUpdated::class]);
        Notification::fake();

        $this->actingAs($admin, 'web')
            ->get("/support/conversations?conversation={$conversation->id}")
            ->assertOk();

        $this->assertDatabaseHas('chat_messages', [
            'id' => $customerMessage->id,
            'is_read' => true,
        ]);
        $this->assertNotNull($customerMessage->fresh()->read_at);

        $this->actingAs($admin, 'web')
            ->post("/support/conversations/{$conversation->id}/messages", [
                'message' => 'Please restart your router.',
                'reply_to_message_id' => $replyTarget->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('chat_messages', [
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'message' => 'Please restart your router.',
            'reply_to_message_id' => $replyTarget->id,
        ]);
        Event::assertDispatched(ChatMessageReceiptsUpdated::class);
    }

    public function test_closing_an_already_closed_conversation_is_safe_to_retry(): void
    {
        $admin = $this->supportAdmin();
        $admin->givePermissionTo('support.update');
        $conversation = ChatConversation::query()->create([
            'user_id' => User::factory()->create()->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::WithAgent,
            'agent_id' => $admin->id,
        ]);
        Event::fake([ChatMessageCreated::class, ChatConversationStatusChanged::class]);

        $close = fn() => $this->actingAs($admin, 'web')
            ->post("/support/conversations/{$conversation->id}/close", [
                'message' => 'We have closed this conversation.',
            ])
            ->assertRedirect();

        $close();
        $close();

        $this->assertSame(ChatConversationStatus::Closed, $conversation->fresh()->status);
        $this->assertDatabaseCount('chat_messages', 1);
        $this->assertDatabaseHas('chat_messages', [
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'message' => 'We have closed this conversation.',
            'is_read' => false,
            'read_at' => null,
        ]);
        Event::assertDispatchedTimes(ChatMessageCreated::class, 1);
        Event::assertDispatchedTimes(ChatConversationStatusChanged::class, 1);
    }

    private function supportAdmin(): Admin
    {
        RolePermissionSeeder::sync();
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['support.menu', 'support.view', 'support.create']);

        return $admin;
    }
}
