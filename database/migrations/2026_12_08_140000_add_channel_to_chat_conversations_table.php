<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table) {
            $table->string('channel', 20)->default('bot')->after('agent_id');
            $table->index(['user_id', 'channel', 'status'], 'chat_conversations_user_channel_status_index');
        });

        DB::table('chat_conversations')
            ->where(function ($query) {
                $query->whereNotNull('agent_id')->orWhereIn('status', ['waiting_agent', 'with_agent']);
            })
            ->update(['channel' => 'staff']);

        DB::table('chat_conversations')
            ->where('channel', 'staff')
            ->where('status', 'open')
            ->whereNotNull('agent_id')
            ->update(['status' => 'with_agent']);
    }

    public function down(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table) {
            $table->dropIndex('chat_conversations_user_channel_status_index');
            $table->dropColumn('channel');
        });
    }
};
