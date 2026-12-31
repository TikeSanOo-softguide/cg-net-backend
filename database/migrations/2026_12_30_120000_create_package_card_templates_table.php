<?php

use App\Support\PackageCardTemplateDesign;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('package_card_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->json('design');
            $table->timestamps();
        });

        $now = now();

        foreach (
            [
                ['key' => 'classic', 'name' => 'Classic Design', 'is_default' => true, 'variant' => 'classic'],
                ['key' => 'highlight', 'name' => 'Image Design', 'is_default' => false, 'variant' => 'highlight'],
            ] as $template
        ) {
            DB::table('package_card_templates')->insert([
                'key' => $template['key'],
                'name' => $template['name'],
                'is_active' => true,
                'is_default' => $template['is_default'],
                'design' => json_encode(PackageCardTemplateDesign::defaults($template['variant'])),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('package_card_templates');
    }
};
