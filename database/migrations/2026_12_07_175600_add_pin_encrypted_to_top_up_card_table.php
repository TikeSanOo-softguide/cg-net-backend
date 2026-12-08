<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('top_up_card', function (Blueprint $table): void {
            $table->text('pin_encrypted')->nullable()->after('pin');
        });
    }

    public function down(): void
    {
        Schema::table('top_up_card', function (Blueprint $table): void {
            $table->dropColumn('pin_encrypted');
        });
    }
};
