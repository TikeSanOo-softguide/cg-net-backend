<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_summary_snapshots', function (Blueprint $table) {
            $table->string('type', 16)->default('full');
            $table->timestamp('window_start')->nullable();
            $table->timestamp('window_end')->nullable();
            $table->index(['type', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('financial_summary_snapshots', function (Blueprint $table) {
            $table->dropIndex(['type', 'status', 'id']);
            $table->dropColumn(['type', 'window_start', 'window_end']);
        });
    }
};
