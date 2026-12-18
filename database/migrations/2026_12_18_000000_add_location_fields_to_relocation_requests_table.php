<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('relocation_requests', function (Blueprint $table) {
            $table->decimal('longitude', 10, 7)->nullable()->after('new_address');
            $table->decimal('latitude', 10, 7)->nullable()->after('longitude');
            $table->decimal('accuracy', 8, 2)->nullable()->after('latitude');
            $table->timestamp('captured_at')->nullable()->after('accuracy');
            $table->string('location_source', 16)->nullable()->after('captured_at');
            $table->string('location_description', 255)->nullable()->after('location_source');
        });
    }

    public function down(): void
    {
        Schema::table('relocation_requests', function (Blueprint $table) {
            $table->dropColumn([
                'longitude',
                'latitude',
                'accuracy',
                'captured_at',
                'location_source',
                'location_description',
            ]);
        });
    }
};
