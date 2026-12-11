<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class ProductionSetupSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            GeneralSettingSeeder::class,
            SupportHotlineSeeder::class,
            AreaSeeder::class,
            PackageSeeder::class,
            CmsSeeder::class,
            AdminSeeder::class,
            AdminRoleSeeder::class,
            RolePermissionSeeder::class,
            OfficeSeeder::class,
            NotificationTemplateSeeder::class,
            LedgerAccountSeeder::class,
            ChatFlowSeeder::class,
            QuickReplySeeder::class,
        ]);
    }
}
