<?php

namespace Database\Seeders;

use App\Models\PackageCardTemplate;
use App\Support\PackageCardTemplateDesign;
use Illuminate\Database\Seeder;

class PackageCardTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach (
            [
                ['key' => 'classic', 'name' => 'Classic Design', 'is_default' => true, 'variant' => 'classic'],
                ['key' => 'highlight', 'name' => 'Image Design', 'is_default' => false, 'variant' => 'highlight'],
            ] as $template
        ) {
            PackageCardTemplate::query()->firstOrCreate(
                ['key' => $template['key']],
                [
                    'name' => $template['name'],
                    'is_active' => true,
                    'is_default' => $template['is_default'],
                    'design' => PackageCardTemplateDesign::defaults($template['variant']),
                ],
            );
        }
    }
}
