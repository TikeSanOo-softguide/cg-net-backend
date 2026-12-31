<?php

namespace Database\Seeders;

use App\Services\AdminNotification\AdminNotificationDelivery;
use App\Support\AppPermissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    private const RETIRED_PERMISSIONS = [
        'billing.create',
        'billing.delete',
        'customers.delete',
        'service-requests.create',
        'service-requests.delete',
    ];

    public function run(): void
    {
        echo "Role permission seeder started\n";

        self::sync();
    }

    public static function sync(): void
    {
        $guard = 'web';

        Permission::query()->where('guard_name', $guard)->whereIn('name', self::RETIRED_PERMISSIONS)->delete();

        foreach (AppPermissions::names() as $name) {
            Permission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => $guard,
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = Permission::query()->where('guard_name', $guard)->whereIn('name', AppPermissions::names())->get();

        $super = Role::query()->firstOrCreate(['name' => AppPermissions::SuperAdmin, 'guard_name' => $guard]);
        $super->syncPermissions($all);

        $staff = Role::query()->firstOrCreate(['name' => AppPermissions::StaffOfficer, 'guard_name' => $guard]);
        $staff->syncPermissions(
            $all->filter(function (Permission $permission): bool {
                return in_array(
                    explode('.', $permission->name)[0],
                    ['dashboard', 'customers', 'packages', 'billing', 'top-up-cards', 'regions', 'cms'],
                    true,
                ) &&
                    !in_array(
                        $permission->name,
                        [
                            AppPermissions::PackageOrderViewPassword,
                            AppPermissions::CustomerPackageViewPassword,
                            AppPermissions::TopUpCardViewPin,
                            AppPermissions::CustomerAdjustBalance,
                            AppPermissions::BillingAdjustBalance,
                        ],
                        true,
                    );
            }),
        );

        $support = Role::query()->firstOrCreate(['name' => AppPermissions::SupportAgent, 'guard_name' => $guard]);
        $support->syncPermissions(
            $all->filter(function (Permission $permission): bool {
                $module = explode('.', $permission->name)[0];

                if (in_array($module, ['dashboard', 'support', 'service-requests', 'failure-types', 'notifications'], true)) {
                    return true;
                }

                return in_array($permission->name, ['customers.menu', 'customers.view'], true);
            }),
        );

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(AdminNotificationDelivery::class)->forgetCachedRecipients();
    }
}
