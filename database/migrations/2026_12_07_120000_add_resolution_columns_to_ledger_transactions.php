<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ledger_transactions', function (Blueprint $table) {
            $table->foreignId('resolved_by')->nullable()->after('actor_id')->constrained('admins')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable()->after('resolved_by');
            $table->index('resolved_at');
            $table->index(['resolved_by', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::table('ledger_transactions', function (Blueprint $table) {
            $table->dropForeign(['resolved_by']);
            $table->dropIndex(['resolved_at']);
            $table->dropIndex(['resolved_by', 'resolved_at']);
            $table->dropColumn(['resolved_by', 'resolved_at']);
        });
    }
};
