<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installation_applications', function (Blueprint $table) {
            $table->decimal('accuracy', 8, 2)->nullable()->after('latitude');
            $table->timestamp('captured_at')->nullable()->after('accuracy');
        });
    }

    public function down(): void
    {
        Schema::table('installation_applications', function (Blueprint $table) {
            $table->dropColumn(['accuracy', 'captured_at']);
        });
    }
};
