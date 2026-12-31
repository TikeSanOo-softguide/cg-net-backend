<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ChatConversationChannelMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_channel_migration_backfills_staff_and_bot_rows(): void
    {
        $migration = require database_path(
            'migrations/2026_12_08_140000_add_channel_to_chat_conversations_table.php',
        );
        $migration->down();

        $user = User::factory()->create();
        $admin = Admin::factory()->create();
        $now = now();

        Schema::drop('chat_conversations');
        Schema::create('chat_conversations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('agent_id')->nullable();
            $table->unsignedBigInteger('current_step_id')->nullable();
            $table->string('status');
            $table->timestamps();
        });

        $rows = [
            ['status' => 'bot', 'agent_id' => null],
            ['status' => 'open', 'agent_id' => null],
            ['status' => 'open', 'agent_id' => $admin->id],
            ['status' => 'waiting_agent', 'agent_id' => null],
            ['status' => 'with_agent', 'agent_id' => null],
        ];

        foreach ($rows as $row) {
            DB::table('chat_conversations')->insert([
                'user_id' => $user->id,
                'agent_id' => $row['agent_id'],
                'current_step_id' => null,
                'status' => $row['status'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $migration->up();

        $this->assertDatabaseHas('chat_conversations', [
            'status' => 'bot',
            'agent_id' => null,
            'channel' => 'bot',
        ]);
        $this->assertDatabaseHas('chat_conversations', [
            'status' => 'open',
            'agent_id' => null,
            'channel' => 'bot',
        ]);
        $this->assertDatabaseHas('chat_conversations', [
            'status' => 'with_agent',
            'agent_id' => $admin->id,
            'channel' => 'staff',
        ]);
        $this->assertDatabaseHas('chat_conversations', [
            'status' => 'waiting_agent',
            'channel' => 'staff',
        ]);
        $this->assertDatabaseHas('chat_conversations', [
            'status' => 'with_agent',
            'channel' => 'staff',
        ]);
    }

}
