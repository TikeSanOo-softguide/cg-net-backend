<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Events\InstallationApplicationStatusChanged;
use App\Events\ServiceRequestStatusChanged;
use App\Models\Admin;
use App\Models\ChangePasswordRequest;
use App\Models\ChangePlanRequest;
use App\Models\FailureReport;
use App\Models\FailureType;
use App\Models\InstallationApplication;
use App\Models\Notification;
use App\Models\RelocationRequest;
use App\Models\User;
use App\Notifications\ServiceRequestStatusNotification;
use App\Services\Package\CgNetProductCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ServiceRequestIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_installation_report_includes_rejected_request_count(): void
    {
        $admin = Admin::factory()->create();
        InstallationApplication::factory()->create([
            'status' => RequestStatus::Rejected,
            'service_type' => 'FTTH',
            'package_detail' => [
                'product_id' => null,
                'product_name' => 'Rejected request',
                'product_speed' => null,
            ],
            'created_at' => now(),
        ]);

        $this->actingAs($admin, 'web')
            ->get('/reports/service-requests?type=installation_application&year=' . now()->year)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('summary.rejected_requests', 1)
                    ->where('summary.cancelled_requests', 0),
            );
    }

    public function test_installation_report_resolves_catalog_names_and_sums_database_quantities(): void
    {
        $admin = Admin::factory()->create();
        $products = [
            ['productID' => 'p1', 'productName' => '国网_100M_1月', 'productSpeed' => '100M'],
            ['productID' => 'p3', 'productName' => '国网_100M_3月', 'productSpeed' => '100M'],
            ['productID' => 'p6', 'productName' => '国网_100M_6月', 'productSpeed' => '100M'],
            ['productID' => 'p12', 'productName' => '国网_100M_12月', 'productSpeed' => '100M'],
        ];
        $catalog = \Mockery::mock(CgNetProductCatalog::class);
        $catalog->shouldReceive('productsForServiceType')->once()->with('CG Router')->andReturn($products);
        $this->app->instance(CgNetProductCatalog::class, $catalog);

        foreach (
            [
                'p1' => ['count' => 1, 'quantity' => 1],
                'p3' => ['count' => 2, 'quantity' => 2],
                'p6' => ['count' => 5, 'quantity' => 3],
                'p12' => ['count' => 6, 'quantity' => 4],
            ]
            as $productId => $package
        ) {
            for ($index = 0; $index < $package['count']; $index++) {
                InstallationApplication::factory()->create([
                    'service_type' => 'CG Router',
                    'quantity' => $package['quantity'],
                    'package_detail' => [
                        'product_id' => $productId,
                        'product_name' => 'Stored name should not override the catalog',
                        'product_speed' => '100M',
                    ],
                    'created_at' => now(),
                ]);
            }
        }

        $this->actingAs($admin, 'web')
            ->get('/reports/service-requests?type=installation_application&year=' . now()->year)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->has('installation_packages', 4)
                    ->where('installation_packages.0.name', '国网_100M_12月')
                    ->where('installation_packages.0.count', 6)
                    ->where('installation_packages.0.quantity', 24)
                    ->where('installation_packages.3.name', '国网_100M_1月')
                    ->where('installation_packages.3.count', 1)
                    ->where('installation_packages.3.quantity', 1),
            );
    }

    public function test_service_request_report_combines_cg_and_cg_router_as_cg_router(): void
    {
        $admin = Admin::factory()->create();
        $package = [
            'network_name' => ['en' => 'CG', 'my' => 'CG', 'zh' => 'CG'],
            'speed' => ['mbps' => 20],
            'term' => ['months' => 1],
        ];

        foreach (['CG', 'CG Router'] as $serviceType) {
            ChangePlanRequest::factory()->create([
                'service_type' => $serviceType,
                'current_package_detail' => $package,
                'new_package_detail' => $package,
                'created_at' => now(),
                'status' => RequestStatus::UnderReview,
            ]);
        }

        $this->actingAs($admin, 'web')
            ->get('/reports/service-requests?type=change_plan&year=' . now()->year)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->has('service_types', 1)
                    ->where('service_types.0.service_type', 'CG Router')
                    ->where('service_types.0.count', 2)
                    ->has('change_plan_packages', 1)
                    ->where('change_plan_packages.0.service_type', 'CG Router')
                    ->where('change_plan_packages.0.count', 2),
            );
    }

    public function test_failure_report_uses_database_failure_types_and_reports_grouped_counts(): void
    {
        $admin = Admin::factory()->create();
        FailureType::query()->create([
            'code' => 'slow_internet',
            'name_en' => 'Slow Internet',
            'name_my' => 'အင်တာနက် နှေးကွေးခြင်း',
            'name_zh' => '网络速度慢',
            'sort_order' => 1,
        ]);
        $deletedFailureType = FailureType::query()->create([
            'code' => 'deleted_type',
            'name_en' => 'Deleted Type',
            'name_my' => 'ဖျက်ထားသော အမျိုးအစား',
            'name_zh' => '已删除类型',
            'sort_order' => 2,
        ]);
        $deletedFailureType->delete();
        FailureReport::factory()
            ->count(2)
            ->create([
                'failure_type' => 'slow',
                'created_at' => now(),
            ]);
        FailureReport::factory()->create([
            'failure_type' => 'deleted_type',
            'created_at' => now(),
        ]);

        $this->actingAs($admin, 'web')
            ->get('/reports/service-requests?type=failure_report&year=' . now()->year)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->has('failure_types', 1)
                    ->where('failure_types.0.type', 'slow_internet')
                    ->where('failure_types.0.name_en', 'Slow Internet')
                    ->where('failure_types.0.count', 2),
            );

        $this->actingAs($admin, 'web')
            ->get('/reports/service-requests?year=' . now()->year)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('filters.type', 'all')
                    ->has('failure_types', 1)
                    ->where('failure_types.0.type', 'slow_internet')
                    ->where('failure_types.0.count', 2),
            );
    }

    public function test_admin_can_approve_or_reject_broadband_application_and_customer_is_notified(): void
    {
        Event::fake([InstallationApplicationStatusChanged::class, ServiceRequestStatusChanged::class]);

        $admin = Admin::factory()->create();
        $user = User::factory()->create();
        $application = InstallationApplication::factory()->create([
            'user_id' => $user->id,
            'status' => RequestStatus::UnderReview,
            'ticket_number' => 'INT-TEST-001',
        ]);

        $this->actingAs($admin, 'web')
            ->patch('/service-requests/installations/' . $application->id . '/status', [
                'status' => RequestStatus::Approved->value,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('installation_applications', [
            'id' => $application->id,
            'status' => RequestStatus::Approved->value,
            'admin_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $user->id,
            'action_type' => 'installation_application',
            'action_id' => (string) $application->id,
            'is_read' => false,
        ]);
        Event::assertDispatched(InstallationApplicationStatusChanged::class);
        Event::assertDispatched(
            ServiceRequestStatusChanged::class,
            fn(ServiceRequestStatusChanged $event) => $event->type === 'installation_application' &&
                $event->requestId === $application->id &&
                $event->status === RequestStatus::Approved,
        );
        Notification::query()
            ->where('user_id', $user->id)
            ->where('action_type', 'installation_application')
            ->where('action_id', (string) $application->id)
            ->firstOrFail()
            ->update(['is_read' => true]);

        $this->actingAs($admin, 'web')
            ->patch('/service-requests/installations/' . $application->id . '/status', [
                'status' => RequestStatus::Rejected->value,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('installation_applications', [
            'id' => $application->id,
            'status' => RequestStatus::Rejected->value,
        ]);
        $this->assertSame(
            1,
            Notification::query()
                ->where('user_id', $user->id)
                ->where('action_type', 'installation_application')
                ->where('action_id', (string) $application->id)
                ->count(),
        );
        $notification = Notification::query()
            ->where('user_id', $user->id)
            ->where('action_type', 'installation_application')
            ->where('action_id', (string) $application->id)
            ->firstOrFail();
        $this->assertSame(RequestStatus::Rejected->value, $notification->template_data['status']);
        $this->assertFalse($notification->is_read);

        Auth::forgetGuards();

        $this->withToken($user->createToken('test')->plainTextToken, 'Bearer')
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.action_type', 'installation_application')
            ->assertJsonPath('data.0.action_id', (string) $application->id)
            ->assertJsonPath('data.0.is_read', false);
    }

    public function test_failure_reports_can_be_filtered_by_created_date_range(): void
    {
        $admin = Admin::factory()->create();
        FailureReport::factory()->create([
            'created_at' => '2026-09-10 12:00:00',
        ]);
        FailureReport::factory()->create([
            'created_at' => '2026-08-31 12:00:00',
        ]);

        $this->actingAs($admin, 'web')
            ->get('/service-requests/failures?from=2026-09-10&to=2026-09-10&status=all')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('reports.total', 1)
                    ->where('filters.from', '2026-09-10')
                    ->where('filters.to', '2026-09-10'),
            );
    }

    public function test_change_plan_requests_can_be_filtered_by_preferred_date_range(): void
    {
        $admin = Admin::factory()->create();
        ChangePlanRequest::factory()->create([
            'preferred_date' => '2026-09-10',
            'created_at' => '2026-09-10 12:00:00',
        ]);
        ChangePlanRequest::factory()->create([
            'preferred_date' => '2026-08-31',
            'created_at' => '2026-08-31 12:00:00',
        ]);

        $this->actingAs($admin, 'web')
            ->get('/service-requests/change-plan?from=2026-09-10&to=2026-09-10&status=all')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('requests.total', 1)
                    ->where('filters.from', '2026-09-10')
                    ->where('filters.to', '2026-09-10'),
            );
    }

    public function test_change_plan_requests_are_ordered_newest_first(): void
    {
        $admin = Admin::factory()->create();
        ChangePlanRequest::factory()->create([
            'created_at' => '2026-09-10 12:00:00',
            'status' => RequestStatus::UnderReview,
        ]);
        $newestRequest = ChangePlanRequest::factory()->create([
            'created_at' => '2026-09-11 12:00:00',
            'status' => RequestStatus::UnderReview,
        ]);

        $this->actingAs($admin, 'web')
            ->get('/service-requests/change-plan')
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page->where('requests.data.0.id', $newestRequest->id));
    }

    public function test_change_password_requests_can_be_filtered_by_created_date_range(): void
    {
        $admin = Admin::factory()->create();
        ChangePasswordRequest::factory()->create([
            'created_at' => '2026-09-10 12:00:00',
        ]);
        ChangePasswordRequest::factory()->create([
            'created_at' => '2026-08-31 12:00:00',
        ]);

        $this->actingAs($admin, 'web')
            ->get('/service-requests/change-password?from=2026-09-10&to=2026-09-10&status=all')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('requests.total', 1)
                    ->where('filters.from', '2026-09-10')
                    ->where('filters.to', '2026-09-10'),
            );
    }

    public function test_all_status_is_preserved_in_service_request_pagination_links(): void
    {
        $admin = Admin::factory()->create();
        $pages = [
            ['/service-requests/relocations', 'requests', fn() => RelocationRequest::factory(), 10],
            ['/service-requests/failures', 'reports', fn() => FailureReport::factory(), 15],
            ['/service-requests/change-password', 'requests', fn() => ChangePasswordRequest::factory(), 15],
            ['/service-requests/change-plan', 'requests', fn() => ChangePlanRequest::factory(), 10],
        ];

        foreach ($pages as [$path, $rowsProp, $factory, $perPage]) {
            for ($index = 0; $index <= $perPage; $index++) {
                $factory()->create([
                    'status' => $index % 2 === 0 ? RequestStatus::UnderReview : RequestStatus::Approved,
                ]);
            }

            $this->actingAs($admin, 'web')
                ->get($path . '?status=all')
                ->assertOk()
                ->assertInertia(
                    fn(Assert $page) => $page
                        ->where('filters.status', '')
                        ->where($rowsProp . '.total', $perPage + 1)
                        ->where(
                            $rowsProp . '.links',
                            fn($links) => collect($links)->contains(
                                fn($link) => str_contains((string) ($link['url'] ?? ''), 'status=all'),
                            ),
                        ),
                );
        }
    }

    public function test_relocation_search_matches_ticket_number(): void
    {
        $admin = Admin::factory()->create();
        RelocationRequest::factory()->create([
            'ticket_number' => 'REL-2026-001',
            'status' => RequestStatus::UnderReview,
        ]);
        RelocationRequest::factory()->create([
            'ticket_number' => 'REL-2026-002',
            'status' => RequestStatus::UnderReview,
        ]);

        $this->actingAs($admin, 'web')
            ->get('/service-requests/relocations?search=REL-2026-001')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('requests.total', 1)
                    ->where('requests.data.0.ticket_number', 'REL-2026-001'),
            );
    }

    public function test_change_plan_cg_filter_includes_both_legacy_and_cg_router_values(): void
    {
        $admin = Admin::factory()->create();
        ChangePlanRequest::factory()->create([
            'service_type' => 'CG',
            'status' => RequestStatus::UnderReview,
        ]);
        ChangePlanRequest::factory()->create([
            'service_type' => 'CG Router',
            'status' => RequestStatus::UnderReview,
        ]);
        ChangePlanRequest::factory()->create([
            'service_type' => 'FTTH',
            'status' => RequestStatus::UnderReview,
        ]);

        $this->actingAs($admin, 'web')
            ->get('/service-requests/change-plan?service_type=CG')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('filters.service_type', 'CG')
                    ->where('requests.total', 2)
                    ->where('stats.total_requests', 2),
            );
    }

    public function test_user_phone_is_searchable_for_every_service_request_type(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create([
            'phone' => '09912345678',
            'broadband_account_number' => 'CG00000123',
        ]);
        $requests = [
            ['/service-requests/installations', 'requests', InstallationApplication::factory()],
            ['/service-requests/failures', 'reports', FailureReport::factory()],
            ['/service-requests/relocations', 'requests', RelocationRequest::factory()],
            ['/service-requests/change-plan', 'requests', ChangePlanRequest::factory()],
            ['/service-requests/change-password', 'requests', ChangePasswordRequest::factory()],
        ];

        foreach ($requests as [$path, $rowsProp, $factory]) {
            $factory->create([
                'user_id' => $user->id,
                'status' => RequestStatus::UnderReview,
            ]);

            $this->actingAs($admin, 'web')
                ->get($path . '?search=09912345678')
                ->assertOk()
                ->assertInertia(fn(Assert $page) => $page->where($rowsProp . '.total', 1));
        }
    }

    public function test_installation_requests_can_be_filtered_by_created_at_date_range(): void
    {
        $admin = Admin::factory()->create();

        foreach (
            ['2026-02-09 23:59:59', '2026-02-10 00:00:00', '2026-02-20 23:59:59', '2026-02-21 00:00:00']
            as $createdAt
        ) {
            InstallationApplication::factory()->create([
                'created_at' => $createdAt,
                'status' => RequestStatus::UnderReview,
            ]);
        }

        $this->actingAs($admin, 'web')
            ->get('/service-requests/installations?from=2026-02-10&to=2026-02-20&status=all')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('requests.total', 2)
                    ->where('filters.from', '2026-02-10')
                    ->where('filters.to', '2026-02-20'),
            );
    }

    public function test_relocation_requests_can_be_filtered_by_preferred_date_range(): void
    {
        $admin = Admin::factory()->create();

        foreach (['2026-02-09', '2026-02-10', '2026-02-20', '2026-02-21', null] as $preferredDate) {
            RelocationRequest::factory()->create([
                'preferred_date' => $preferredDate,
                'status' => RequestStatus::UnderReview,
            ]);
        }

        $this->actingAs($admin, 'web')
            ->get('/service-requests/relocations?from=2026-02-10&to=2026-02-20&status=all')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('requests.total', 2)
                    ->where('filters.from', '2026-02-10')
                    ->where('filters.to', '2026-02-20'),
            );
    }

    public function test_change_plan_requests_use_preferred_date_instead_of_created_date_for_filtering(): void
    {
        $admin = Admin::factory()->create();

        foreach (
            [
                ['preferred_date' => '2026-02-09', 'created_at' => '2026-02-15'],
                ['preferred_date' => '2026-02-10', 'created_at' => '2026-03-01'],
                ['preferred_date' => '2026-02-20', 'created_at' => '2026-01-01'],
                ['preferred_date' => '2026-02-21', 'created_at' => '2026-02-15'],
            ]
            as $dates
        ) {
            ChangePlanRequest::factory()->create([...$dates, 'status' => RequestStatus::UnderReview]);
        }

        $this->actingAs($admin, 'web')
            ->get('/service-requests/change-plan?from=2026-02-10&to=2026-02-20&status=all')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('requests.total', 2)
                    ->where('filters.from', '2026-02-10')
                    ->where('filters.to', '2026-02-20'),
            );
    }

    public function test_search_does_not_match_failure_description_or_change_password_wifi_name(): void
    {
        $admin = Admin::factory()->create();
        FailureReport::factory()->create([
            'description' => 'failure-description-only-token',
            'status' => RequestStatus::UnderReview,
        ]);
        ChangePasswordRequest::factory()->create([
            'new_wifi_name' => 'wifi-name-only-token',
            'status' => RequestStatus::UnderReview,
        ]);

        $this->actingAs($admin, 'web')
            ->get('/service-requests/failures?search=failure-description-only-token')
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page->where('reports.total', 0));

        $this->actingAs($admin, 'web')
            ->get('/service-requests/change-password?search=wifi-name-only-token')
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page->where('requests.total', 0));
    }

    public function test_admin_relocation_status_change_broadcasts_to_the_customer(): void
    {
        Event::fake([ServiceRequestStatusChanged::class]);

        $admin = Admin::factory()->create();
        $user = User::factory()->create();
        $relocation = RelocationRequest::factory()->create([
            'user_id' => $user->id,
            'status' => RequestStatus::UnderReview,
            'ticket_number' => 'REL-RT-1',
        ]);

        $this->actingAs($admin, 'web')
            ->patch('/service-requests/relocations/' . $relocation->id . '/status', [
                'status' => RequestStatus::Approved->value,
            ])
            ->assertRedirect();

        Event::assertDispatched(
            ServiceRequestStatusChanged::class,
            fn(ServiceRequestStatusChanged $event) => $event->userId === $user->id &&
                $event->type === 'relocation' &&
                $event->requestId === $relocation->id &&
                $event->status === RequestStatus::Approved,
        );
    }

    public function test_admin_status_changes_notify_app_for_terminal_service_request_statuses_only(): void
    {
        Event::fake([ServiceRequestStatusChanged::class]);
        NotificationFacade::fake();

        $admin = Admin::factory()->create();
        $requestCases = [
            [
                'type' => 'failure_report',
                'path' => '/service-requests/failures',
                'factory' => FailureReport::factory(),
            ],
            [
                'type' => 'relocation',
                'path' => '/service-requests/relocations',
                'factory' => RelocationRequest::factory(),
            ],
            [
                'type' => 'change_password',
                'path' => '/service-requests/change-password',
                'factory' => ChangePasswordRequest::factory(),
            ],
            [
                'type' => 'change_plan',
                'path' => '/service-requests/change-plan',
                'factory' => ChangePlanRequest::factory(),
            ],
        ];

        foreach ($requestCases as $case) {
            $user = User::factory()->create();
            $user->deviceTokens()->create(['token' => 'service-request-' . $case['type']]);
            $serviceRequest = $case['factory']->create([
                'user_id' => $user->id,
                'status' => RequestStatus::UnderReview,
                'ticket_number' => strtoupper($case['type']) . '-001',
            ]);
            $url = $case['path'] . '/' . $serviceRequest->id . '/status';

            $this->actingAs($admin, 'web')
                ->patch($url, ['status' => RequestStatus::Approved->value])
                ->assertRedirect();

            NotificationFacade::assertSentTo(
                $user,
                ServiceRequestStatusNotification::class,
                fn(ServiceRequestStatusNotification $notification): bool => $notification->type === $case['type'] &&
                    $notification->status === RequestStatus::Approved->value,
            );

            $this->actingAs($admin, 'web')
                ->patch($url, ['status' => RequestStatus::Cancelled->value])
                ->assertRedirect();

            $storedNotification = Notification::query()
                ->where('user_id', $user->id)
                ->where('action_type', $case['type'])
                ->where('action_id', (string) $serviceRequest->id)
                ->firstOrFail();
            $this->assertSame(RequestStatus::Approved->value, $storedNotification->template_data['status']);
            $this->assertSame(
                "Request {$serviceRequest->ticket_number} has been approved.",
                $storedNotification->renderedContent('en')['description'],
            );
            $this->assertFalse($storedNotification->is_read);

            $this->actingAs($admin, 'web')
                ->patch($url, ['status' => RequestStatus::UnderReview->value])
                ->assertRedirect();

            $this->assertSame(
                1,
                Notification::query()
                    ->where('user_id', $user->id)
                    ->where('action_type', $case['type'])
                    ->where('action_id', (string) $serviceRequest->id)
                    ->count(),
            );
            $this->assertSame(RequestStatus::Approved->value, $storedNotification->fresh()->template_data['status']);
            NotificationFacade::assertSentToTimes($user, ServiceRequestStatusNotification::class, 1);
        }
    }
}
