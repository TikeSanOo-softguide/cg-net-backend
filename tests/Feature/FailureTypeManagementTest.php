<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\Admin;
use App\Models\FailureReport;
use App\Models\FailureType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class FailureTypeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_failure_types_start_empty(): void
    {
        $this->assertDatabaseCount('failure_types', 0);
    }

    public function test_admin_can_create_update_reorder_and_soft_delete_failure_types(): void
    {
        $admin = Admin::factory()->create();

        $created = $this->actingAs($admin, 'web')
            ->postJson('/service-requests/failure-types', [
                'name_en' => 'Network Failure',
                'name_my' => 'ကွန်ရက်ပြဿနာ',
                'name_zh' => '网络故障',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'network_failure')
            ->assertJsonPath('data.sort_order', 0);
        $firstId = $created->json('data.id');

        $secondId = $this->postJson('/service-requests/failure-types', [
            'code' => 'router_issue',
            'name_en' => 'Router Issue',
            'name_my' => 'Router ပြဿနာ',
            'name_zh' => '路由器问题',
            'sort_order' => 2,
        ])
            ->assertCreated()
            ->json('data.id');

        $this->putJson("/service-requests/failure-types/{$firstId}", [
            'code' => 'cannot_change_code',
            'name_en' => 'Updated Network Failure',
            'name_my' => 'ပြင်ဆင်ထားသော ကွန်ရက်ပြဿနာ',
            'name_zh' => '更新后的网络故障',
            'sort_order' => 3,
        ])
            ->assertOk()
            ->assertJsonPath('data.code', 'network_failure')
            ->assertJsonPath('data.name_en', 'Updated Network Failure');

        $this->postJson('/service-requests/failure-types/reorder', [
            'orders' => [['id' => $firstId, 'sort_order' => 0], ['id' => $secondId, 'sort_order' => 1]],
        ])->assertOk();

        $this->assertDatabaseHas('failure_types', ['id' => $firstId, 'sort_order' => 0]);
        $this->deleteJson("/service-requests/failure-types/{$secondId}")->assertOk();
        $this->assertSoftDeleted('failure_types', ['id' => $secondId]);
    }

    public function test_admin_can_reuse_code_from_soft_deleted_failure_type(): void
    {
        $admin = Admin::factory()->create();
        $deletedType = FailureType::query()->create($this->typeAttributes('reusable_code'));
        $deletedType->delete();

        $this->actingAs($admin, 'web')
            ->postJson('/service-requests/failure-types', [
                'code' => 'reusable_code',
                'name_en' => 'Reused code',
                'name_my' => 'ပြန်သုံးသော ကုဒ်',
                'name_zh' => '重复使用的代码',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'reusable_code');
    }

    public function test_admin_cannot_reuse_code_from_active_failure_type(): void
    {
        $admin = Admin::factory()->create();
        FailureType::query()->create($this->typeAttributes('active_code'));

        $this->actingAs($admin, 'web')
            ->postJson('/service-requests/failure-types', [
                'code' => 'active_code',
                'name_en' => 'Duplicate code',
                'name_my' => 'ထပ်နေသော ကုဒ်',
                'name_zh' => '重复代码',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
    }

    public function test_failure_type_sort_order_is_limited_to_9999(): void
    {
        $admin = Admin::factory()->create();
        $payload = [
            'name_en' => 'Sort boundary',
            'name_my' => 'အစီအစဉ် ကန့်သတ်ချက်',
            'name_zh' => '排序边界',
            'sort_order' => 10000,
        ];

        $this->actingAs($admin, 'web')
            ->postJson('/service-requests/failure-types', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sort_order');

        $payload['sort_order'] = 9999;
        $type = $this->postJson('/service-requests/failure-types', $payload)
            ->assertCreated()
            ->json('data');
        $typeId = $type['id'];

        $this->putJson("/service-requests/failure-types/{$typeId}", [
            ...$payload,
            'sort_order' => 10000,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sort_order');

        $this->putJson("/service-requests/failure-types/{$typeId}", [
            ...$payload,
            'sort_order' => 9999,
        ])->assertOk();

        $this->postJson('/service-requests/failure-types/reorder', [
            'orders' => [['id' => $typeId, 'sort_order' => 10000]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('orders.0.sort_order');

        $this->postJson('/service-requests/failure-types/reorder', [
            'orders' => [['id' => $typeId, 'sort_order' => 9999]],
        ])->assertOk();
    }

    public function test_admin_can_bulk_soft_delete_failure_types(): void
    {
        $admin = Admin::factory()->create();
        $first = FailureType::query()->create($this->typeAttributes('bulk_first'));
        $second = FailureType::query()->create($this->typeAttributes('bulk_second'));

        $this->actingAs($admin, 'web')
            ->delete('/service-requests/failure-types/bulk-destroy', [
                'ids' => [$first->id, $second->id],
            ])
            ->assertRedirect();

        $this->assertSoftDeleted('failure_types', ['id' => $first->id]);
        $this->assertSoftDeleted('failure_types', ['id' => $second->id]);
    }

    public function test_failure_type_used_by_a_report_cannot_be_deleted(): void
    {
        $admin = Admin::factory()->create();
        $type = FailureType::query()->create($this->typeAttributes('used_type'));
        $report = FailureReport::factory()->create([
            'failure_type' => $type->code,
            'admin_id' => null,
        ]);
        $report->delete();

        $this->actingAs($admin, 'web')
            ->deleteJson("/service-requests/failure-types/{$type->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', __('failure_types.in_use'));

        $this->assertDatabaseHas('failure_types', [
            'id' => $type->id,
            'deleted_at' => null,
        ]);
    }

    public function test_bulk_delete_skips_failure_types_used_by_reports(): void
    {
        $admin = Admin::factory()->create();
        $usedType = FailureType::query()->create($this->typeAttributes('used_in_bulk'));
        $unusedType = FailureType::query()->create($this->typeAttributes('unused_in_bulk'));
        FailureReport::factory()->create([
            'failure_type' => $usedType->code,
            'admin_id' => null,
        ]);

        $this->actingAs($admin, 'web')
            ->delete('/service-requests/failure-types/bulk-destroy', [
                'ids' => [$usedType->id, $unusedType->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'failure_types.bulk_deleted')
            ->assertSessionMissing('error');

        $this->assertDatabaseHas('failure_types', [
            'id' => $usedType->id,
            'deleted_at' => null,
        ]);
        $this->assertSoftDeleted('failure_types', ['id' => $unusedType->id]);
    }

    public function test_bulk_delete_reports_error_when_all_selected_failure_types_are_in_use(): void
    {
        $admin = Admin::factory()->create();
        $type = FailureType::query()->create($this->typeAttributes('all_used'));
        FailureReport::factory()->create([
            'failure_type' => $type->code,
            'admin_id' => null,
        ]);

        $this->actingAs($admin, 'web')
            ->delete('/service-requests/failure-types/bulk-destroy', [
                'ids' => [$type->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'failure_types.bulk_in_use')
            ->assertSessionMissing('success');

        $this->assertDatabaseHas('failure_types', [
            'id' => $type->id,
            'deleted_at' => null,
        ]);
    }

    public function test_long_failure_type_name_is_accepted_and_generated_code_fits_column(): void
    {
        $admin = Admin::factory()->create();
        $name = 'Task: Implement Types – Admin CMS';

        $response = $this->actingAs($admin, 'web')
            ->postJson('/service-requests/failure-types', [
                'name_en' => $name,
                'name_my' => 'ရှည်လျားသော အမျိုးအစား',
                'name_zh' => '较长的故障类型',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name_en', $name);

        $this->assertLessThanOrEqual(24, strlen($response->json('data.code')));
        $this->assertMatchesRegularExpression('/^[a-z0-9_]{1,24}$/', $response->json('data.code'));
    }

    public function test_failure_type_routes_require_failure_type_permissions(): void
    {
        $this->autoGrantPermissions = false;
        $admin = Admin::factory()->create();
        $type = FailureType::query()->create($this->typeAttributes('restricted'));
        foreach ([
            'failure-types.menu',
            'failure-types.create',
            'failure-types.update',
            'failure-types.delete',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->actingAs($admin, 'web')->getJson('/service-requests/failure-types')->assertForbidden();
        $admin->givePermissionTo('failure-types.menu');

        $this->actingAs($admin, 'web')->getJson('/service-requests/failure-types')->assertOk();
        $this->actingAs($admin, 'web')
            ->postJson('/service-requests/failure-types', [
                'name_en' => 'Custom type',
                'name_my' => 'စိတ်ကြိုက်',
                'name_zh' => '自定义',
            ])
            ->assertForbidden();
        $admin->givePermissionTo('failure-types.create');
        $this->actingAs($admin, 'web')
            ->postJson('/service-requests/failure-types', [
                'name_en' => 'Custom type',
                'name_my' => 'စိတ်ကြိုက်',
                'name_zh' => '自定义',
            ])
            ->assertCreated();
        $this->actingAs($admin, 'web')
            ->putJson("/service-requests/failure-types/{$type->id}", [
                'name_en' => 'Restricted',
                'name_my' => 'ကန့်သတ်',
                'name_zh' => '受限',
            ])
            ->assertForbidden();
        $this->actingAs($admin, 'web')
            ->postJson('/service-requests/failure-types/reorder', [
                'orders' => [['id' => $type->id, 'sort_order' => 0]],
            ])
            ->assertForbidden();
        $admin->givePermissionTo('failure-types.update');
        $this->actingAs($admin, 'web')
            ->putJson("/service-requests/failure-types/{$type->id}", [
                'name_en' => 'Allowed update',
                'name_my' => 'ခွင့်ပြုထားသော ပြင်ဆင်မှု',
                'name_zh' => '允许更新',
            ])
            ->assertOk();
        $this->actingAs($admin, 'web')
            ->deleteJson("/service-requests/failure-types/{$type->id}")
            ->assertForbidden();
        $this->actingAs($admin, 'web')
            ->deleteJson('/service-requests/failure-types/bulk-destroy', ['ids' => [$type->id]])
            ->assertForbidden();
        $admin->givePermissionTo('failure-types.delete');
        $this->actingAs($admin, 'web')
            ->deleteJson("/service-requests/failure-types/{$type->id}")
            ->assertOk();
    }

    public function test_failure_type_names_cannot_exceed_100_characters(): void
    {
        $admin = Admin::factory()->create();
        $longName = str_repeat('A', 101);

        $this->actingAs($admin, 'web')
            ->postJson('/service-requests/failure-types', [
                'name_en' => $longName,
                'name_my' => $longName,
                'name_zh' => $longName,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name_en', 'name_my', 'name_zh']);
    }

    public function test_mobile_types_endpoint_returns_non_deleted_types_in_order(): void
    {
        $later = FailureType::query()->create($this->typeAttributes('later', 3));
        $earlier = FailureType::query()->create($this->typeAttributes('earlier', 1));
        $sameOrder = FailureType::query()->create($this->typeAttributes('same_order', 1));
        $deleted = FailureType::query()->create($this->typeAttributes('deleted', 2));
        $deleted->delete();
        $user = User::factory()->create();
        $token = $user->createToken('failure-types')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/failure-reports/types')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $earlier->id)
            ->assertJsonPath('data.1.id', $sameOrder->id)
            ->assertJsonPath('data.2.id', $later->id)
            ->assertJsonPath('data.0.code', 'earlier');
    }

    public function test_admin_can_filter_failure_types_by_creation_date_range(): void
    {
        $admin = Admin::factory()->create();
        $oldType = FailureType::query()->create($this->typeAttributes('old_type', 0));
        $oldType->forceFill(['created_at' => '2025-03-01 10:00:00'])->save();
        $dateMatch = FailureType::query()->create($this->typeAttributes('date_match', 1));
        $dateMatch->forceFill(['created_at' => '2025-03-10 10:00:00'])->save();

        $this->actingAs($admin, 'web')
            ->getJson('/service-requests/failure-types?from=2025-03-10&to=2025-03-10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'date_match')
            ->assertJsonPath('filters.from', '2025-03-10')
            ->assertJsonPath('filters.to', '2025-03-10');
    }

    public function test_admin_can_sort_failure_types_by_sort_order(): void
    {
        $admin = Admin::factory()->create();
        FailureType::query()->create($this->typeAttributes('first_order', 1));
        FailureType::query()->create($this->typeAttributes('last_order', 9));

        $this->actingAs($admin, 'web')
            ->getJson('/service-requests/failure-types?sort=sort_order&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'last_order')
            ->assertJsonPath('filters.sort', 'sort_order')
            ->assertJsonPath('filters.direction', 'desc');
    }

    public function test_custom_type_created_in_admin_can_be_submitted_by_mobile_api(): void
    {
        config([
            'services.telegram.bot_token' => 'test-bot-token',
            'services.telegram.chat_id' => 'test-chat-id',
        ]);
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true], 200)]);
        $admin = Admin::factory()->create();

        $created = $this->actingAs($admin, 'web')
            ->postJson('/service-requests/failure-types', [
                'code' => 'fiber_line_damage',
                'name_en' => 'Fiber line damage',
                'name_my' => 'ဖိုင်ဘာကြိုး ပျက်စီးမှု',
                'name_zh' => '光纤线路损坏',
            ])
            ->assertCreated();
        $this->assertSame('fiber_line_damage', $created->json('data.code'));

        $user = User::factory()->create(['broadband_account_number' => 'CG87654321']);
        $token = $user->createToken('failure-report')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/failure-reports/create', [
                'broadband_account_number' => 'CG87654321',
                'failure_type' => 'fiber_line_damage',
                'description' => 'The fiber line is damaged.',
                'contact_name' => 'Test Customer',
                'contact_phone' => '95922345678',
            ])
            ->assertCreated()
            ->assertJsonPath('data.failure_type', 'fiber_line_damage');

        $this->assertDatabaseHas('failure_reports', [
            'id' => $response->json('data.id'),
            'failure_type' => 'fiber_line_damage',
        ]);
    }

    public function test_report_type_can_be_changed_to_an_existing_type(): void
    {
        $type = FailureType::query()->create($this->typeAttributes('old_category'));
        $replacement = FailureType::query()->create($this->typeAttributes('replacement_category'));
        $user = User::factory()->create(['broadband_account_number' => 'CG12345678']);
        $report = FailureReport::factory()->create([
            'user_id' => $user->id,
            'broadband_account_number' => 'CG12345678',
            'failure_type' => $type->code,
            'status' => RequestStatus::UnderReview,
            'admin_id' => null,
        ]);
        $token = $user->createToken('failure-report-update')->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/failure-reports/{$report->id}", [
                'broadband_account_number' => 'CG12345678',
                'failure_type' => $replacement->code,
                'description' => 'Updated details.',
                'contact_name' => 'Test Customer',
                'contact_phone' => '95922345678',
            ])
            ->assertOk()
            ->assertJsonPath('data.failure_type', 'replacement_category');
    }

    private function typeAttributes(string $code, int $sortOrder = 0): array
    {
        return [
            'code' => $code,
            'name_en' => ucfirst(str_replace('_', ' ', $code)),
            'name_my' => 'အမျိုးအစား',
            'name_zh' => '类别',
            'sort_order' => $sortOrder,
        ];
    }
}
