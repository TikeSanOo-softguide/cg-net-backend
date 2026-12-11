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
        $modelMorphKey = $columnNames['model_morph_key'] ?? 'model_id';
        $permissionsTable = $tableNames['permissions'];
        $rolePermissionsTable = $tableNames['role_has_permissions'];
        $modelPermissionsTable = $tableNames['model_has_permissions'];
        $guard = 'web';

        foreach (AppPermissions::groups() as $group) {
            $viewPermission = AppPermissions::name($group['module'], 'view');
            $menuPermission = AppPermissions::name($group['module'], 'menu');

            DB::table($permissionsTable)->insertOrIgnore([
                'name' => $menuPermission,
                'guard_name' => $guard,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $viewPermissionId = DB::table($permissionsTable)
                ->where('name', $viewPermission)
                ->where('guard_name', $guard)
                ->value('id');
            $menuPermissionId = DB::table($permissionsTable)
                ->where('name', $menuPermission)
                ->where('guard_name', $guard)
                ->value('id');

            if ($viewPermissionId === null || $menuPermissionId === null) {
                continue;
            }

            $roleIds = DB::table($rolePermissionsTable)
                ->where($permissionPivot, $viewPermissionId)
                ->pluck($rolePivot);

            foreach ($roleIds->chunk(500) as $roleIdChunk) {
                DB::table($rolePermissionsTable)->insertOrIgnore(
                    $roleIdChunk
                        ->map(fn (int $roleId): array => [
                            $permissionPivot => $menuPermissionId,
                            $rolePivot => $roleId,
                        ])
                        ->all(),
                );
            }

            $directAssignments = DB::table($modelPermissionsTable)
                ->where($permissionPivot, $viewPermissionId)
                ->get([$modelMorphKey, 'model_type']);

            foreach ($directAssignments->chunk(500) as $assignmentChunk) {
                DB::table($modelPermissionsTable)->insertOrIgnore(
                    $assignmentChunk
                        ->map(fn (object $assignment): array => [
                            $permissionPivot => $menuPermissionId,
                            $modelMorphKey => $assignment->{$modelMorphKey},
                            'model_type' => $assignment->model_type,
                        ])
                        ->all(),
                );
            }
        }
    }

    public function down(): void
    {
        $names = array_map(
            fn (array $group): string => AppPermissions::name($group['module'], 'menu'),
            AppPermissions::groups(),
        );

        DB::table(config('permission.table_names.permissions'))
            ->whereIn('name', $names)
            ->where('guard_name', 'web')
            ->delete();
    }
};
