<?php

namespace App\Http\Controllers\ServiceRequest;

use App\Enums\ActivityLogEvent;

use App\Enums\ActivityLogName;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\InstallationApplication;
use App\Services\AdminNotification\AdminNotificationReadStatus;
use App\Services\ServiceRequest\InstallationApplicationStatusNotificationService;
use App\Support\StoresPublicImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Enum;
use Inertia\Inertia;
use Inertia\Response;

class BroadbandApplicationRequestController extends Controller
{
    public function index(Request $request, AdminNotificationReadStatus $readStatus): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $search = trim($filters['search'] ?? '');
        $from = $filters['from'] ?? '';
        $to = $filters['to'] ?? '';
        $serviceType = $request->string('service_type')->toString();
        if (!in_array($serviceType, ['FTTH', 'CG'], true)) {
            $serviceType = '';
        }
        $status = $request->has('status')
            ? ($request->string('status')->toString() === 'all'
                ? ''
                : $request->string('status')->toString())
            : RequestStatus::UnderReview->value;
        $openRequestId = $request->integer('open_request');

        $broadbandApplication = InstallationApplication::query()
            ->with(['user:id,name,phone,broadband_account_number', 'admin:id,username'])
            ->when($openRequestId < 1 && $search !== '', function ($query) use ($search): void {
                $search = "%{$search}%";

                $query->where(function ($query) use ($search): void {
                    $query
                        ->whereLike('contact_phone', $search)
                        ->orWhereLike('contact_name', $search)
                        ->orWhereLike('ticket_number', $search)
                        ->orWhereHas(
                            'user',
                            fn($q) => $q
                                ->whereLike('name', $search)
                                ->orWhereLike('phone', $search)
                                ->orWhereLike('broadband_account_number', $search),
                        );
                });
            })
            ->when(
                $openRequestId < 1 && $serviceType !== '',
                fn($query) => $query->whereIn(
                    'service_type',
                    $serviceType === 'CG' ? ['CG', 'CG Router'] : [$serviceType],
                ),
            )
            ->when(
                $openRequestId < 1 &&
                    $status !== '' &&
                    in_array($status, array_column(RequestStatus::cases(), 'value'), true),
                fn($query) => $query->where('status', $status),
            )
            ->when($openRequestId < 1 && $from !== '', fn($query) => $query->whereDate('created_at', '>=', $from))
            ->when($openRequestId < 1 && $to !== '', fn($query) => $query->whereDate('created_at', '<=', $to))
            ->when($openRequestId > 0, fn($query) => $query->whereKey($openRequestId))
            ->orderByDesc('created_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $unreadRequestIds = $readStatus->unreadReferenceIds(
            (int) $request->user()->getAuthIdentifier(),
            'installation_application',
            $broadbandApplication->getCollection()->pluck('id')->all(),
        );
        $broadbandApplication->through(
            fn(InstallationApplication $application): array => [
                ...$application->toArray(),
                'image_url' => StoresPublicImage::url($application->image_url),
                'notification_unread' => in_array($application->id, $unreadRequestIds, true),
            ],
        );

        return Inertia::render('ServiceRequests/BroadbandApplication/Index', [
            'requests' => $broadbandApplication,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'service_type' => $serviceType,
                'from' => $from,
                'to' => $to,
            ],
            'statuses' => array_column(RequestStatus::cases(), 'value'),
            'stats' => $this->stats($status, $serviceType),
        ]);
    }

    public function updateStatus(
        Request $request,
        InstallationApplication $installationApplication,
        InstallationApplicationStatusNotificationService $statusNotifications,
    ): RedirectResponse {
        $validated = $request->validate([
            'status' => ['required', new Enum(RequestStatus::class)],
        ]);

        $oldStatus = $installationApplication->status;

        $installationApplication->update([
            'status' => $validated['status'],
            'admin_id' => $request->user()->id,
        ]);

        activity(ActivityLogName::InstallationApplication->value)
            ->causedBy($request->user())
            ->performedOn($installationApplication)
            ->event(ActivityLogEvent::StatusUpdated->value)
            ->log($validated['status']);

        if ($oldStatus !== $installationApplication->status) {
            $statusNotifications->notify($installationApplication->refresh());
        }

        return back()->with('success', 'requests.status_updated');
    }

    private function stats(string $status, string $serviceType): array
    {
        $applications = InstallationApplication::query()
            ->when(
                $status !== '' && in_array($status, array_column(RequestStatus::cases(), 'value'), true),
                fn($query) => $query->where('status', $status),
            )
            ->when(
                $serviceType !== '',
                fn($query) => $query->whereIn(
                    'service_type',
                    $serviceType === 'CG' ? ['CG', 'CG Router'] : [$serviceType],
                ),
            );

        return [
            'total_requests' => (clone $applications)->count(),
            'under_reviews_requests' => (clone $applications)->where('status', RequestStatus::UnderReview)->count(),
            'approved_requests' => (clone $applications)->where('status', RequestStatus::Approved)->count(),
            'cancelled_requests' => (clone $applications)->where('status', RequestStatus::Cancelled)->count(),
            'rejected_requests' => (clone $applications)->where('status', RequestStatus::Rejected)->count(),
        ];
    }
}
