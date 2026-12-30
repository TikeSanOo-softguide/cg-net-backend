<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('chat_conversations')
            ->where('channel', 'staff')
            ->where('status', 'waiting_agent')
            ->update(['status' => 'open']);
    }

    public function down(): void {}
};
