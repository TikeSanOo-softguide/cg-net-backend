<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('failure_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name_en', 100);
            $table->string('name_my', 100);
            $table->string('name_zh', 100);
            $table->integer('sort_order')->default(0);
            $table->timestamps(0);
            $table->softDeletes('deleted_at', 0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failure_types');
    }
};
