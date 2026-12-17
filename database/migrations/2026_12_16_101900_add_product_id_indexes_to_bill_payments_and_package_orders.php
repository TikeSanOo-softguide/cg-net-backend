<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bill_payments', function (Blueprint $table): void {
            $table->index('product_id');
        });

        Schema::table('package_orders', function (Blueprint $table): void {
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::table('bill_payments', function (Blueprint $table): void {
            $table->dropIndex(['product_id']);
        });

        Schema::table('package_orders', function (Blueprint $table): void {
            $table->dropIndex(['product_id']);
        });
    }
};
