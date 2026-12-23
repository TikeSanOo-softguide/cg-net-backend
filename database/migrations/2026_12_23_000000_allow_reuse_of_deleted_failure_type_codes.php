<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('failure_types', function (Blueprint $table): void {
            $table->dropUnique('failure_types_code_unique');
            $table->index('code');
        });
    }

    public function down(): void
    {
        Schema::table('failure_types', function (Blueprint $table): void {
            $table->dropIndex('failure_types_code_index');
            $table->unique('code');
        });
    }
};
