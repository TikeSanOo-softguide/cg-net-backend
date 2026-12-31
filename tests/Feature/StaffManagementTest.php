<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Support\AppPermissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RolePermissionSeeder::sync();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_guests_cannot_view_staff_or_roles(): void
    {
        $this->get('/staff')->assertRedirect('/login');
        $this->get('/roles')->assertRedirect('/login');
    }

    public function test_admins_without_permission_are_forbidden(): void
    {
        $this->autoGrantPermissions = false;
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'web')->get('/staff')->assertForbidden();

        $this->assertDatabaseHas('security_logs', [
            'actor_type' => Admin::class,
            'actor_id' => $admin->id,
            'event' => 'unauthorized_access',
        ]);

        $this->actingAs($admin, 'web')->get('/roles')->assertForbidden();
    }

    public function test_admins_can_list_staff_and_assign_multiple_roles(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);

        $staffRole = Role::query()->where('name', AppPermissions::StaffOfficer)->firstOrFail();
        $supportRole = Role::query()->where('name', AppPermissions::SupportAgent)->firstOrFail();

        $this->actingAs($actor, 'web')
            ->get('/staff')
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page->component('Staff/Index'));

        $this->actingAs($actor, 'web')
            ->post('/staff', [
                'username' => 'ops',
                'password' => 'password',
                'password_confirmation' => 'password',
                'status' => 'active',
                'role_ids' => [$staffRole->id, $supportRole->id],
            ])
            ->assertRedirect('/staff');

        $created = Admin::query()->where('username', 'ops')->firstOrFail();
        $this->assertTrue($created->hasRole(AppPermissions::StaffOfficer));
        $this->assertTrue($created->hasRole(AppPermissions::SupportAgent));

        $this->actingAs($actor, 'web')
            ->get('/staff/' . $created->id)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->component('Staff/Show')
                    ->where('staffMember.username', 'ops')
                    ->has('staffMember.roles', 2),
            );
    }

    public function test_staff_can_be_filtered_by_created_at_date_range(): void
    {
        $actor = Admin::factory()->create(['created_at' => '2026-09-01 12:00:00']);
        $actor->assignRole(AppPermissions::SuperAdmin);
        Admin::factory()->create(['created_at' => '2026-09-09 23:59:59']);
        $matchingStaff = Admin::factory()->create(['created_at' => '2026-09-10 00:00:00']);
        Admin::factory()->create(['created_at' => '2026-09-11 00:00:00']);

        $this->actingAs($actor, 'web')
            ->get('/staff?from=2026-09-10&to=2026-09-10')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('staff.total', 1)
                    ->where('staff.data.0.id', $matchingStaff->id)
                    ->where('filters.from', '2026-09-10')
                    ->where('filters.to', '2026-09-10'),
            );
    }

    public function test_only_super_admins_can_assign_super_admin_role_to_staff(): void
    {
        $this->autoGrantPermissions = false;
        $superRole = Role::query()->where('name', AppPermissions::SuperAdmin)->firstOrFail();
        $staffRole = Role::query()->where('name', AppPermissions::StaffOfficer)->firstOrFail();
        $limitedActor = Admin::factory()->create();
        $limitedActor->givePermissionTo(['staff.menu', 'staff.view', 'staff.create', 'staff.update']);

        $this->actingAs($limitedActor, 'web')
            ->get('/staff')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page->where(
                    'roles',
                    fn($roles): bool => $roles->doesntContain(fn(array $role): bool => $role['id'] === $superRole->id),
                ),
            );

        $this->actingAs($limitedActor, 'web')
            ->from('/staff')
            ->post('/staff', [
                'username' => 'restricted',
                'password' => 'password',
                'password_confirmation' => 'password',
                'status' => 'active',
                'role_ids' => [$superRole->id],
            ])
            ->assertRedirect('/staff')
            ->assertSessionHasErrors('role_ids.0');

        $target = Admin::factory()->create();
        $target->assignRole($staffRole);

        $this->actingAs($limitedActor, 'web')
            ->from('/staff')
            ->put('/staff/' . $target->id, [
                'username' => $target->username,
                'password' => '',
                'status' => 'active',
                'role_ids' => [$superRole->id],
            ])
            ->assertRedirect('/staff')
            ->assertSessionHasErrors('role_ids.0');

        $this->assertTrue($target->fresh()->hasRole(AppPermissions::StaffOfficer));
        $this->assertDatabaseMissing('admins', ['username' => 'restricted']);

        $superActor = Admin::factory()->create();
        $superActor->assignRole(AppPermissions::SuperAdmin);

        $this->actingAs($superActor, 'web')
            ->get('/staff')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page->where(
                    'roles',
                    fn($roles): bool => $roles->contains(fn(array $role): bool => $role['id'] === $superRole->id),
                ),
            );

        $this->actingAs($superActor, 'web')
            ->post('/staff', [
                'username' => 'privileged',
                'password' => 'password',
                'password_confirmation' => 'password',
                'status' => 'active',
                'role_ids' => [$superRole->id],
            ])
            ->assertRedirect('/staff');

        $this->assertTrue(
            Admin::query()->where('username', 'privileged')->firstOrFail()->hasRole(AppPermissions::SuperAdmin),
        );
    }

    public function test_menu_permission_is_separate_from_view_action_permission(): void
    {
        $this->autoGrantPermissions = false;
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['customers.menu', 'roles.menu']);
        $customer = User::factory()->create();

        $this->actingAs($admin, 'web')->get('/customers')->assertOk();

        $this->actingAs($admin, 'web')
            ->withHeader('Accept', 'application/json')
            ->get('/customers/' . $customer->id)
            ->assertForbidden();

        $this->actingAs($admin, 'web')
            ->get('/roles')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page->where(
                    'matrix',
                    fn($matrix): bool => $matrix->contains(
                        fn(array $group): bool => $group['module'] === 'customers' &&
                            $group['menuPermission'] === 'customers.menu' &&
                            count($group['permissions']) === 5 &&
                        $group['permissions'][0]['name'] === 'customers.view' &&
                        $group['permissions'][3]['name'] === AppPermissions::CustomerAdjustBalance &&
                        $group['permissions'][4]['name'] === AppPermissions::CustomerPackageViewPassword,
                    ) &&
                        $matrix->contains(
                            fn(array $group): bool => $group['module'] === 'billing' &&
                                count($group['permissions']) === 4 &&
                                $group['permissions'][3]['name'] === AppPermissions::BillingAdjustBalance,
                        ) &&
                        $matrix->contains(
                            fn(array $group): bool => $group['module'] === 'service-requests' &&
                                count($group['permissions']) === 2 &&
                                $group['permissions'][1]['name'] === 'service-requests.update',
                        ) &&
                        $matrix->contains(
                            fn(array $group): bool => $group['module'] === 'failure-types' &&
                                $group['menuPermission'] === 'failure-types.menu' &&
                                array_column($group['permissions'], 'name') === [
                                    'failure-types.view',
                                    'failure-types.create',
                                    'failure-types.update',
                                    'failure-types.delete',
                                ],
                        ),
                ),
            );
    }

    public function test_role_permission_seeder_removes_retired_permissions(): void
    {
        $role = Role::query()->create([
            'name' => 'Legacy Customer Manager',
            'guard_name' => 'web',
        ]);
        $retiredPermissions = [
            'billing.create',
            'billing.delete',
            'customers.delete',
            'service-requests.create',
            'service-requests.delete',
        ];

        foreach ($retiredPermissions as $name) {
            $role->givePermissionTo(
                Permission::query()->create([
                    'name' => $name,
                    'guard_name' => 'web',
                ]),
            );
        }

        RolePermissionSeeder::sync();

        foreach ($retiredPermissions as $name) {
            $this->assertDatabaseMissing('permissions', ['name' => $name, 'guard_name' => 'web']);
            $this->assertFalse($role->fresh()->permissions()->where('name', $name)->exists());
        }

        $superAdminRole = Role::query()->where('name', AppPermissions::SuperAdmin)->firstOrFail();
        $staffOfficerRole = Role::query()->where('name', AppPermissions::StaffOfficer)->firstOrFail();
        $this->assertTrue($superAdminRole->hasPermissionTo(AppPermissions::PackageOrderViewPassword, 'web'));
        $this->assertTrue($superAdminRole->hasPermissionTo(AppPermissions::TopUpCardViewPin, 'web'));
        $this->assertTrue($superAdminRole->hasPermissionTo(AppPermissions::CustomerAdjustBalance, 'web'));
        $this->assertTrue($superAdminRole->hasPermissionTo(AppPermissions::BillingAdjustBalance, 'web'));
        $this->assertFalse($staffOfficerRole->hasPermissionTo(AppPermissions::PackageOrderViewPassword, 'web'));
        $this->assertFalse($staffOfficerRole->hasPermissionTo(AppPermissions::TopUpCardViewPin, 'web'));
        $this->assertFalse($staffOfficerRole->hasPermissionTo(AppPermissions::CustomerAdjustBalance, 'web'));
        $this->assertFalse($staffOfficerRole->hasPermissionTo(AppPermissions::BillingAdjustBalance, 'web'));
    }

    public function test_staff_create_validates_required_fields(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);

        $this->actingAs($actor, 'web')
            ->from('/staff/create')
            ->post('/staff', [
                'username' => 'ab',
                'password' => 'short',
                'password_confirmation' => 'mismatch',
                'status' => '',
                'role_ids' => [],
            ])
            ->assertRedirect('/staff/create')
            ->assertSessionHasErrors(['username', 'password', 'status', 'role_ids']);
    }

    public function test_staff_username_must_start_with_a_letter(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $staffRole = Role::query()->where('name', AppPermissions::StaffOfficer)->firstOrFail();

        $this->actingAs($actor, 'web')
            ->from('/staff')
            ->post('/staff', [
                'username' => '1ops',
                'password' => 'password',
                'password_confirmation' => 'password',
                'status' => 'active',
                'role_ids' => [$staffRole->id],
            ])
            ->assertRedirect('/staff')
            ->assertSessionHasErrors('username');
    }

    public function test_staff_usernames_accept_chinese_and_myanmar_characters(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $staffRole = Role::query()->where('name', AppPermissions::StaffOfficer)->firstOrFail();

        $this->actingAs($actor, 'web')
            ->post('/staff', [
                'username' => '中文用户',
                'password' => 'password',
                'password_confirmation' => 'password',
                'status' => 'active',
                'role_ids' => [$staffRole->id],
            ])
            ->assertRedirect('/staff');

        $staff = Admin::query()->where('username', '中文用户')->firstOrFail();

        $this->actingAs($actor, 'web')
            ->put('/staff/' . $staff->id, [
                'username' => 'မြန်မာစာ',
                'password' => '',
                'status' => 'active',
                'role_ids' => [$staffRole->id],
            ])
            ->assertRedirect('/staff/' . $staff->id);

        $this->assertSame('မြန်မာစာ', $staff->fresh()->username);
    }

    public function test_admins_can_create_update_and_delete_a_role_with_permission_matrix(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);

        $this->actingAs($actor, 'web')
            ->get('/roles')
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page->component('Roles/Index')->has('roles'));

        $this->actingAs($actor, 'web')
            ->post('/roles', [
                'name' => 'Billing Desk',
                'permissions' => ['dashboard.view', 'billing.view', 'billing.update'],
            ])
            ->assertRedirect('/roles');

        $role = Role::query()->where('name', 'Billing Desk')->firstOrFail();
        $this->assertTrue($role->hasPermissionTo('billing.view', 'web'));
        $this->assertFalse($role->hasPermissionTo('customers.view', 'web'));

        $this->actingAs($actor, 'web')
            ->put('/roles/' . $role->id, [
                'name' => 'Billing Desk',
                'permissions' => ['dashboard.view', 'billing.view'],
            ])
            ->assertRedirect('/roles');

        $this->assertFalse($role->fresh()->hasPermissionTo('billing.update', 'web'));

        $this->actingAs($actor, 'web')
            ->delete('/roles/' . $role->id)
            ->assertRedirect('/roles');

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_role_requires_a_name_and_at_least_one_permission(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);

        $this->actingAs($actor, 'web')
            ->from('/roles')
            ->post('/roles', [
                'name' => '',
                'permissions' => [],
            ])
            ->assertRedirect('/roles')
            ->assertSessionHasErrors(['name', 'permissions']);

        $this->actingAs($actor, 'web')
            ->from('/roles')
            ->post('/roles', [
                'name' => 'A',
                'permissions' => ['dashboard.view'],
            ])
            ->assertRedirect('/roles')
            ->assertSessionHasErrors(['name']);

        $this->actingAs($actor, 'web')
            ->from('/roles')
            ->post('/roles', [
                'name' => 'Reports Only',
                'permissions' => [],
            ])
            ->assertRedirect('/roles')
            ->assertSessionHasErrors(['permissions']);
    }

    public function test_super_admin_role_cannot_be_deleted(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $super = Role::query()->where('name', AppPermissions::SuperAdmin)->firstOrFail();

        $this->actingAs($actor, 'web')
            ->from('/roles')
            ->delete('/roles/' . $super->id)
            ->assertRedirect('/roles')
            ->assertSessionHasErrors('delete');
    }

    public function test_staff_cannot_access_cms_without_cms_view(): void
    {
        $this->autoGrantPermissions = false;
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['dashboard.view', 'staff.menu', 'staff.view']);

        $this->actingAs($admin, 'web')->get('/cms/promotions')->assertRedirect();

        $this->actingAs($admin, 'web')->get('/staff')->assertOk();
    }

    public function test_admins_can_bulk_delete_staff_skipping_self(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $first = Admin::factory()->create();
        $second = Admin::factory()->create();

        $this->actingAs($actor, 'web')
            ->from('/staff')
            ->delete('/staff/bulk-destroy', ['ids' => [$actor->id, $first->id, $second->id]])
            ->assertRedirect('/staff')
            ->assertSessionHas('success', 'common.bulk_deleted')
            ->assertSessionHasErrors(['delete' => 'staff.bulk_delete_partial']);

        $this->assertNotSoftDeleted($actor);
        $this->assertSoftDeleted($first);
        $this->assertSoftDeleted($second);
    }

    public function test_bulk_delete_staff_fails_when_only_self_is_selected(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);

        $this->actingAs($actor, 'web')
            ->from('/staff')
            ->delete('/staff/bulk-destroy', ['ids' => [$actor->id]])
            ->assertRedirect('/staff')
            ->assertSessionHasErrors(['delete' => 'staff.cannot_delete_self']);

        $this->assertNotSoftDeleted($actor);
    }

    public function test_admins_can_bulk_delete_roles_skipping_super_admin(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $super = Role::query()->where('name', AppPermissions::SuperAdmin)->firstOrFail();

        $first = Role::query()->create(['name' => 'Night Desk', 'guard_name' => 'web']);
        $second = Role::query()->create(['name' => 'Field Ops', 'guard_name' => 'web']);

        $this->actingAs($actor, 'web')
            ->from('/roles')
            ->delete('/roles/bulk-destroy', ['ids' => [$super->id, $first->id, $second->id]])
            ->assertRedirect('/roles')
            ->assertSessionHas('success', 'common.bulk_deleted')
            ->assertSessionHasErrors(['delete' => 'staff.bulk_delete_roles_partial']);

        $this->assertDatabaseHas('roles', ['id' => $super->id]);
        $this->assertDatabaseMissing('roles', ['id' => $first->id]);
        $this->assertDatabaseMissing('roles', ['id' => $second->id]);
    }

    public function test_bulk_delete_roles_fails_when_only_locked_or_in_use_roles_are_selected(): void
    {
        $actor = Admin::factory()->create();
        $actor->assignRole(AppPermissions::SuperAdmin);
        $super = Role::query()->where('name', AppPermissions::SuperAdmin)->firstOrFail();

        $this->actingAs($actor, 'web')
            ->from('/roles')
            ->delete('/roles/bulk-destroy', ['ids' => [$super->id]])
            ->assertRedirect('/roles')
            ->assertSessionHasErrors(['delete' => 'staff.cannot_delete_super_admin_role']);

        $this->assertDatabaseHas('roles', ['id' => $super->id]);
    }
}
