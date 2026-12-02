<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('service_type', 16)->nullable()->change();
        });

        Schema::table('installation_applications', function (Blueprint $table) {
            $table->string('service_type', 16)->nullable()->change();
        });

        Schema::table('change_plan_requests', function (Blueprint $table) {
            $table->string('service_type', 16)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('service_type', 8)->nullable()->change();
        });

        Schema::table('installation_applications', function (Blueprint $table) {
            $table->string('service_type', 8)->nullable()->change();
        });

        Schema::table('change_plan_requests', function (Blueprint $table) {
            $table->string('service_type', 8)->nullable()->change();
        });
    }
};
