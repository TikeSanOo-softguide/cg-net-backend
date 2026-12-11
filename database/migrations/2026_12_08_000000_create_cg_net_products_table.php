<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cg_net_products', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('product_id', 64);
            $table->string('product_name');
            $table->string('product_name_en')->nullable();
            $table->string('product_name_my')->nullable();
            $table->string('product_name_zh')->nullable();
            $table->decimal('product_price', 12, 2);
            $table->unsignedInteger('month_cycle');
            $table->string('month_cycle_unit', 16);
            $table->string('product_line');
            $table->string('product_line_en')->nullable();
            $table->string('product_line_my')->nullable();
            $table->string('product_line_zh')->nullable();
            $table->string('product_speed', 64);
            $table->string('total_data')->nullable();
            $table->decimal('installation_fee', 12, 2)->nullable();
            $table->string('display_color', 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_special')->default(false);
            $table->boolean('is_available')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['type', 'product_id']);
            $table->index(['type', 'is_active', 'is_available', 'sort_order'], 'cg_net_product_visibility_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cg_net_products');
    }
};
