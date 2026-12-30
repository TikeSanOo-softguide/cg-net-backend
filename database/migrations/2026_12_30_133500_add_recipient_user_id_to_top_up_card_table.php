<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('top_up_card', function (Blueprint $table): void {
            $table
                ->foreignId('recipient_user_id')
                ->nullable()
                ->after('redeemed_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->index(['recipient_user_id', 'deleted_at'], 'top_up_card_recipient_user_deleted_at_index');
        });

    }

    public function down(): void
    {
        Schema::table('top_up_card', function (Blueprint $table): void {
            $table->dropForeign(['recipient_user_id']);
            $table->dropIndex('top_up_card_recipient_user_deleted_at_index');
            $table->dropColumn('recipient_user_id');
        });
    }
};
