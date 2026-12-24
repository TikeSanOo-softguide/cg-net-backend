<?php

use App\Support\AppPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $tableNames = config('permission.table_names');
        $columnNames = config('permission.column_names');
        $permissionPivot = $columnNames['permission_pivot_key'] ?? 'permission_id';
        $rolePivot = $columnNames['role_pivot_key'] ?? 'role_id';
        $permissionsTable = $tableNames['permissions'];
        $rolesTable = $tableNames['roles'];
        $rolePermissionsTable = $tableNames['role_has_permissions'];
        $guard = 'web';

        foreach ([
            AppPermissions::PackageOrderViewPassword,
            AppPermissions::TopUpCardViewPin,
            AppPermissions::CustomerAdjustBalance,
            AppPermissions::BillingAdjustBalance,
        ] as $name) {
            DB::table($permissionsTable)->insertOrIgnore([
                'name' => $name,
                'guard_name' => $guard,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $permissionId = DB::table($permissionsTable)
                ->where('name', $name)
                ->where('guard_name', $guard)
                ->value('id');

            $roleIds = DB::table($rolesTable)
                ->where('name', AppPermissions::SuperAdmin)
                ->where('guard_name', $guard)
                ->pluck('id');

            foreach ($roleIds->chunk(500) as $roleIdChunk) {
                DB::table($rolePermissionsTable)->insertOrIgnore(
                    $roleIdChunk
                        ->map(fn (int $roleId): array => [
                            $permissionPivot => $permissionId,
                            $rolePivot => $roleId,
                        ])
                        ->all(),
                );
            }
        }
    }

    public function down(): void
    {
        DB::table(config('permission.table_names.permissions'))
            ->whereIn('name', [
                AppPermissions::PackageOrderViewPassword,
                AppPermissions::TopUpCardViewPin,
                AppPermissions::CustomerAdjustBalance,
                AppPermissions::BillingAdjustBalance,
            ])
            ->where('guard_name', 'web')
            ->delete();
    }
};
