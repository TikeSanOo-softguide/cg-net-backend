<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Events\InstallationApplicationStatusChanged;
use App\Events\ServiceRequestStatusChanged;
use App\Models\Admin;
use App\Models\ChangePasswordRequest;
use App\Models\ChangePlanRequest;
use App\Models\FailureReport;
use App\Models\InstallationApplication;
use App\Models\Notification;
use App\Models\RelocationRequest;
use App\Models\User;
use App\Notifications\ServiceRequestStatusNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ServiceRequestIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_approve_or_cancel_broadband_application_and_customer_is_notified(): void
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
                'status' => RequestStatus::Cancelled->value,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('installation_applications', [
            'id' => $application->id,
            'status' => RequestStatus::Cancelled->value,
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
        $this->assertSame(RequestStatus::Cancelled->value, $notification->template_data['status']);
        $this->assertFalse($notification->is_read);

        Auth::forgetGuards();

        $this->withToken($user->createToken('test')->plainTextToken, 'Bearer')
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.action_type', 'installation_application')
            ->assertJsonPath('data.0.action_id', (string) $application->id)
            ->assertJsonPath('data.0.is_read', false);
    }

    public function test_request_type_pages_ignore_date_range_query_parameters(): void
    {
        $admin = Admin::factory()->create();
        $pages = [
            [
                '/service-requests/installations',
                'requests',
                fn(string $date) => InstallationApplication::factory()->create([
                    'created_at' => $date,
                ]),
            ],
            [
                '/service-requests/failures',
                'reports',
                fn(string $date) => FailureReport::factory()->create([
                    'created_at' => $date,
                ]),
            ],
            [
                '/service-requests/relocations',
                'requests',
                fn(string $date) => RelocationRequest::factory()->create([
                    'created_at' => $date,
                ]),
            ],
            [
                '/service-requests/change-plan',
                'requests',
                fn(string $date) => ChangePlanRequest::factory()->create([
                    'created_at' => $date,
                ]),
            ],
            [
                '/service-requests/change-password',
                'requests',
                fn(string $date) => ChangePasswordRequest::factory()->create([
                    'created_at' => $date,
                ]),
            ],
        ];

        foreach ($pages as [$path, $rowsProp, $createRequest]) {
            $createRequest('2026-09-10 12:00:00');
            $createRequest('2026-08-31 12:00:00');

            $this->actingAs($admin, 'web')
                ->get($path . '?from=2026-09-10&to=2026-09-10&status=all')
                ->assertOk()
                ->assertInertia(
                    fn(Assert $page) => $page->where($rowsProp . '.total', 2)->where('stats.total_requests', 2),
                );
        }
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
