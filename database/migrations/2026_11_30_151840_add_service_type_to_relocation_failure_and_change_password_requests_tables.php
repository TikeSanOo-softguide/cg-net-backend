<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('relocation_requests', function (Blueprint $table) {
            $table->string('service_type', 16)->nullable();
        });

        Schema::table('failure_reports', function (Blueprint $table) {
            $table->string('service_type', 16)->nullable();
        });

        Schema::table('change_password_requests', function (Blueprint $table) {
            $table->string('service_type', 16)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('relocation_requests', function (Blueprint $table) {
            $table->dropColumn('service_type');
        });

        Schema::table('failure_reports', function (Blueprint $table) {
            $table->dropColumn('service_type');
        });

        Schema::table('change_password_requests', function (Blueprint $table) {
            $table->dropColumn('service_type');
        });
    }
};
