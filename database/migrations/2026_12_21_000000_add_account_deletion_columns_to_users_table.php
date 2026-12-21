<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('deletion_status', 16)->nullable()->after('status')->index();
            $table->timestamp('deletion_requested_at')->nullable()->after('deletion_status');
            $table->timestamp('deletion_completed_at')->nullable()->after('deletion_requested_at');
            $table->uuid('deletion_reference')->nullable()->unique()->after('deletion_completed_at');
            $table->string('deletion_failure_reason', 255)->nullable()->after('deletion_reference');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['deletion_reference']);
            $table->dropColumn([
                'deletion_status',
                'deletion_requested_at',
                'deletion_completed_at',
                'deletion_reference',
                'deletion_failure_reason',
            ]);
        });
    }
};
