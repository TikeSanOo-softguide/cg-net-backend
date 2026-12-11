<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installation_applications', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->nullable()->after('package_detail');
            $table->decimal('longitude', 10, 7)->nullable()->after('quantity');
            $table->decimal('latitude', 10, 7)->nullable()->after('longitude');
        });
    }

    public function down(): void
    {
        Schema::table('installation_applications', function (Blueprint $table) {
            $table->dropColumn(['quantity', 'longitude', 'latitude']);
        });
    }
};
