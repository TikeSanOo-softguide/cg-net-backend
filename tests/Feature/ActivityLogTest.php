<?php

namespace Tests\Feature;

use App\Enums\ActivityLogEvent;
use App\Enums\ActivityLogName;
use App\Models\Admin;
use App\Models\Area;
use App\Models\Region;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_log_index_exposes_all_events_when_no_log_is_selected(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create();

        activity(ActivityLogName::Customers->value)
            ->causedBy($admin)
            ->performedOn($user)
            ->event(ActivityLogEvent::Created->value)
            ->log('customer_created');

        $this->actingAs($admin, 'web')
            ->get('/logs/activity')
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page->where('filterOptions.event', ActivityLogEvent::values()));
    }

    public function test_activity_log_index_exposes_events_for_the_selected_log(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create();

        activity(ActivityLogName::Customers->value)
            ->causedBy($admin)
            ->performedOn($user)
            ->event(ActivityLogEvent::Created->value)
            ->log('customer_created');

        activity(ActivityLogName::Customers->value)
            ->causedBy($admin)
            ->performedOn($user)
            ->event(ActivityLogEvent::Updated->value)
            ->log('customer_updated');
        activity(ActivityLogName::PackageOrders->value)
            ->causedBy($admin)
            ->event(ActivityLogEvent::Completed->value)
            ->log('order_completed');

        $this->actingAs($admin, 'web')->get('/logs/activity?log=customers')->assertOk()->assertInertia(
            fn(Assert $page) => $page
                ->component('Logs/ActivityLog/Index')
                ->where('filterOptions.event', ActivityLogName::eventMap()[ActivityLogName::Customers->value])
                ->where('filterOptions.log', ActivityLogName::groupedValues())
                ->where('filterOptions.log.0.group', 'menu.customers_list')
                ->where('filterOptions.log.0.options.0', 'customers')
                ->where('filterOptions.log.1.group', 'menu.billing')
                ->where('filterOptions.log.1.options', ['package_orders', 'bill_payments'])
                ->where('filterOptions.log.2.group', 'menu.service_setup')
                ->where('filterOptions.log.2.options', [
                    'network',
                    'speed',
                    'term',
                    'addon',
                    'package',
                    'state',
                    'region',
                    'area',
                ])
                ->where('filterOptions.log.3.group', 'menu.service_requests')
                ->where('filterOptions.log.3.options', [
                    'installation_application',
                    'failure_report',
                    'relocation_request',
                    'change_plan_request',
                    'change_password_request',
                    'service-requests',
                ])
                ->where('filterOptions.log.4.group', 'menu.top_up_card_management')
                ->where('filterOptions.log.4.options', [
                    'top_up_card_office',
                    'top_up_card_batch_import',
                    'top_up_cards',
                ])
                ->where('filterOptions.log.5.group', 'menu.notifications')
                ->where('filterOptions.log.5.options', [
                    'announcement',
                    'promotion',
                    'push_notification',
                    'notification_template',
                ]),
        );
    }

    public function test_failure_report_activity_filter_only_exposes_status_updates(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'web')
            ->get('/logs/activity?log=failure_report')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page->where('filterOptions.event', [ActivityLogEvent::StatusUpdated->value]),
            );
    }

    public function test_activity_log_index_filters_by_selected_event_and_log(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create();

        activity(ActivityLogName::Customers->value)
            ->causedBy($admin)
            ->performedOn($user)
            ->event(ActivityLogEvent::Created->value)
            ->log('customer_created');

        activity(ActivityLogName::Customers->value)
            ->causedBy($admin)
            ->performedOn($user)
            ->event(ActivityLogEvent::Updated->value)
            ->log('customer_updated');

        $this->actingAs($admin, 'web')
            ->get('/logs/activity?event=created&log=customers')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->has('logs.data', 1)
                    ->where('logs.data.0.event', 'created')
                    ->where('logs.data.0.log_name', 'customers')
                    ->where('logs.data.0.description', 'customer_created'),
            );
    }

    public function test_activity_log_stores_device_metadata_from_the_request(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create();
        $this->app->instance(
            'request',
            Request::create(
                '/customers',
                'POST',
                server: [
                    'HTTP_X_DEVICE_ID' => '2616a47c-d2e3-4e82-a269-c52eba7130ab',
                    'HTTP_X_DEVICE_NAME' => 'Web',
                    'HTTP_X_PLATFORM' => 'web',
                    'HTTP_USER_AGENT' => 'cg-admin',
                    'REMOTE_ADDR' => '192.168.10.148',
                ],
            ),
        );

        activity(ActivityLogName::Customers->value)
            ->causedBy($admin)
            ->performedOn($user)
            ->event(ActivityLogEvent::Created->value)
            ->withProperties(['name' => 'Alice'])
            ->log('customer_created');

        $this->actingAs($admin, 'web')
            ->get('/logs/activity?event=created&log=customers')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->has('logs.data', 1)
                    ->where('logs.data.0.meta_data.name', 'Alice')
                    ->where('logs.data.0.meta_data.device_id', '2616a47c-d2e3-4e82-a269-c52eba7130ab')
                    ->where('logs.data.0.meta_data.device_name', 'Web')
                    ->where('logs.data.0.meta_data.platform', 'web')
                    ->where('logs.data.0.meta_data.ip_address', '192.168.10.148')
                    ->where('logs.data.0.meta_data.user_agent', 'cg-admin'),
            );
    }

    public function test_activity_log_export_includes_ip_address(): void
    {
        $admin = Admin::factory()->create();

        activity(ActivityLogName::Customers->value)
            ->causedBy($admin)
            ->withProperties(['ip_address' => '192.0.2.10'])
            ->log('customer_created');

        Excel::fake();

        $this->actingAs($admin, 'web')->get('/logs/activity/export')->assertOk();

        Excel::assertDownloaded('activity-logs.xlsx', function ($export): bool {
            $headings = $export->headings();
            $ipAddressIndex = array_search('IP Address', $headings, true);

            if (
                $headings !== [
                    'Actor',
                    'Device name',
                    'IP Address',
                    'Event',
                    'Action',
                    'Subject',
                    'Log',
                    'Occurred At',
                    'Metadata',
                ] ||
                $ipAddressIndex === false
            ) {
                return false;
            }

            $activity = $export->query()->first();

            return $activity !== null && $export->map($activity)[$ipAddressIndex] === '192.0.2.10';
        });
    }

    public function test_activity_log_index_shows_properties_for_logs_without_old_and_new_diff(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create();

        activity(ActivityLogName::Customers->value)
            ->causedBy($admin)
            ->performedOn($user)
            ->event(ActivityLogEvent::Created->value)
            ->withProperties([
                'name' => 'Alice',
                'status' => 'active',
            ])
            ->log('customer_created');

        $this->actingAs($admin, 'web')
            ->get('/logs/activity?event=created&log=customers')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->has('logs.data', 1)
                    ->where('logs.data.0.meta_data.name', 'Alice')
                    ->where('logs.data.0.meta_data.status', 'active'),
            );
    }

    public function test_region_state_and_area_changes_are_logged(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'web')
            ->post(route('regions.states.store'), [
                'name_en' => 'North State',
                'name_zh' => '北州',
                'name_my' => 'North State MM',
                'latitude' => 16.8,
                'longitude' => 96.2,
            ])
            ->assertRedirect(route('regions.index'));
        $state = State::query()->firstOrFail();

        $this->actingAs($admin, 'web')
            ->put(route('regions.states.update', $state), [
                'name_en' => 'Updated North State',
                'name_zh' => '更新北州',
                'name_my' => 'Updated North State MM',
                'latitude' => 16.9,
                'longitude' => 96.3,
            ])
            ->assertRedirect(route('regions.index'));

        $this->actingAs($admin, 'web')
            ->post(route('regions.regions.store'), [
                'name_en' => 'North Region',
                'name_zh' => '北區',
                'name_my' => 'North Region MM',
                'state_id' => $state->id,
                'latitude' => 16.8,
                'longitude' => 96.2,
            ])
            ->assertRedirect(route('regions.index'));
        $region = Region::query()->firstOrFail();

        $this->actingAs($admin, 'web')
            ->put(route('regions.regions.update', $region), [
                'name_en' => 'Updated North Region',
                'name_zh' => '更新北區',
                'name_my' => 'Updated North Region MM',
                'state_id' => $state->id,
                'latitude' => 16.9,
                'longitude' => 96.3,
            ])
            ->assertRedirect(route('regions.index'));

        Area::factory()
            ->count(15)
            ->create(['region_id' => $region->id]);

        $this->actingAs($admin, 'web')
            ->post(route('regions.areas.store'), [
                'name_en' => 'North Area',
                'name_zh' => '北區域',
                'name_my' => 'North Area MM',
                'region_id' => $region->id,
                'latitude' => 16.8,
                'longitude' => 96.2,
            ])
            ->assertRedirect(route('regions.index'));
        $area = Area::query()->orderByDesc('id')->firstOrFail();

        $this->from('/regions?area_page=2')
            ->actingAs($admin, 'web')
            ->put(route('regions.areas.update', $area), [
                'name_en' => 'Updated North Area',
                'name_zh' => '更新北區域',
                'name_my' => 'Updated North Area MM',
                'region_id' => $region->id,
                'latitude' => 16.9,
                'longitude' => 96.3,
            ])
            ->assertRedirect('/regions?area_page=2');

        $this->actingAs($admin, 'web')
            ->get('/regions?area_page=2')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('areas.current_page', 2)
                    ->where('areas.data.0.id', $area->id)
                    ->where('areas.data.0.name_en', 'Updated North Area'),
            );

        $this->actingAs($admin, 'web')
            ->delete(route('regions.areas.destroy', $area))
            ->assertRedirect(route('regions.index'));
        Area::query()->where('region_id', $region->id)->delete();
        $this->actingAs($admin, 'web')
            ->delete(route('regions.regions.destroy', $region))
            ->assertRedirect(route('regions.index'));
        $this->actingAs($admin, 'web')
            ->delete(route('regions.states.destroy', $state))
            ->assertRedirect(route('regions.index'));

        $this->assertSame(
            9,
            Activity::query()
                ->whereIn('log_name', [
                    ActivityLogName::State->value,
                    ActivityLogName::Region->value,
                    ActivityLogName::Area->value,
                ])
                ->where('causer_id', $admin->id)
                ->whereIn('description', [
                    'state_created',
                    'state_updated',
                    'state_deleted',
                    'region_created',
                    'region_updated',
                    'region_deleted',
                    'area_created',
                    'area_updated',
                    'area_deleted',
                ])
                ->count(),
        );
    }

    public function test_bulk_deleting_states_regions_and_areas_logs_deleted_ids_once(): void
    {
        $admin = Admin::factory()->create();
        $state = State::factory()->create();
        $region = Region::factory()->for($state)->create();
        $area = Area::factory()->for($region)->create();

        $this->actingAs($admin, 'web')
            ->delete(route('regions.areas.bulk-destroy'), [
                'ids' => [$area->id],
            ])
            ->assertRedirect(route('regions.index'));

        $this->actingAs($admin, 'web')
            ->delete(route('regions.regions.bulk-destroy'), [
                'ids' => [$region->id],
            ])
            ->assertRedirect(route('regions.index'));

        $this->actingAs($admin, 'web')
            ->delete(route('regions.states.bulk-destroy'), [
                'ids' => [$state->id],
            ])
            ->assertRedirect(route('regions.index'));

        foreach (
            [
                ['areas_bulk_deleted', ActivityLogName::Area, $area],
                ['regions_bulk_deleted', ActivityLogName::Region, $region],
                ['states_bulk_deleted', ActivityLogName::State, $state],
            ]
            as [$description, $logName, $model]
        ) {
            $activity = Activity::query()
                ->where('log_name', $logName->value)
                ->where('causer_id', $admin->id)
                ->where('description', $description)
                ->sole();

            $this->assertSame('bulk_deleted', $activity->event);
            $this->assertSame([$model->id], $activity->properties->get('ids'));
        }
    }
}
