<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('failure_report_questions', function (Blueprint $table) {
            $table->id();
            $table->string('failure_type', 24)->nullable()->index();
            $table->string('question_en');
            $table->string('question_my');
            $table->string('question_zh');
            $table->string('field_type', 20)->default('text');
            $table->jsonb('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failure_report_questions');
    }
};
