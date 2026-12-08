<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ledger_transactions', function (Blueprint $table) {
            $table->string('status', 16)->default('processing')->change();
        });

        Schema::table('bill_payments', function (Blueprint $table) {
            $table->string('status', 16)->default('processing')->change();
        });

        Schema::table('package_orders', function (Blueprint $table) {
            $table->string('status', 16)->default('processing')->change();
        });
    }

    public function down(): void
    {
        Schema::table('ledger_transactions', function (Blueprint $table) {
            $table->string('status', 16)->default('pending')->change();
        });

        Schema::table('bill_payments', function (Blueprint $table) {
            $table->string('status', 16)->default('pending')->change();
        });

        Schema::table('package_orders', function (Blueprint $table) {
            $table->string('status', 32)->default('processing')->change();
        });
    }
};
