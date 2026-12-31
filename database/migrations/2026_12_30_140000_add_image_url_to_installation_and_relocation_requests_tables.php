<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('installation_applications', function (Blueprint $table) {
            $table->string('image_url')->nullable();
        });

        Schema::table('relocation_requests', function (Blueprint $table) {
            $table->string('image_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('installation_applications', function (Blueprint $table) {
            $table->dropColumn('image_url');
        });

        Schema::table('relocation_requests', function (Blueprint $table) {
            $table->dropColumn('image_url');
        });
    }
};
