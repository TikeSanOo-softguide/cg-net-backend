<?php

namespace App\Http\Controllers\ServiceRequest;

use App\Enums\ActivityLogEvent;

use App\Enums\ActivityLogName;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\ChangePlanRequest;
use App\Services\AdminNotification\AdminNotificationReadStatus;
use App\Services\ServiceRequest\ServiceRequestStatusPublisher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Enum;
use Inertia\Inertia;
use Inertia\Response;

class ChangePlanRequestController extends Controller
{
    public function index(Request $request, AdminNotificationReadStatus $readStatus): Response
    {
        $dateFilters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = $dateFilters['from'] ?? '';
        $to = $dateFilters['to'] ?? '';
        $search = trim((string) $request->string('search'));
        $serviceType = $request->string('service_type')->toString();
        if (! in_array($serviceType, ['FTTH', 'CG'], true)) {
            $serviceType = '';
        }
        $status = $request->has('status')
            ? ($request->string('status')->toString() === 'all'
                ? ''
                : $request->string('status')->toString())
            : RequestStatus::UnderReview->value;
        $openRequestId = $request->integer('open_request');

        $changePlanRequests = ChangePlanRequest::query()
            ->with([
                'user:id,name,phone',
                'admin:id,username',
            ])
            ->when($openRequestId < 1 && $search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query
                        ->whereLike('contact_name', '%' . $search . '%')
                        ->orWhereLike('contact_phone', '%' . $search . '%')
                        ->orWhereHas('user', function ($user) use ($search): void {
                            $user
                                ->whereLike('name', '%' . $search . '%')
                                ->orWhereLike('phone', '%' . $search . '%');
                        })
                        ->orWhereLike('broadband_account_number', '%' . $search . '%')
                        ->orWhereLike('ticket_number', '%' . $search . '%');
                });
            })
            ->when(
                $openRequestId < 1 && $serviceType !== '',
                fn ($query) => $query->whereIn(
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
            ->orderBy('preferred_date')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $unreadRequestIds = $readStatus->unreadReferenceIds(
            (int) $request->user()->getAuthIdentifier(),
            'change_plan_request',
            $changePlanRequests->getCollection()->pluck('id')->all(),
        );
        $changePlanRequests->through(fn (ChangePlanRequest $changePlanRequest): array => [
            ...$changePlanRequest->toArray(),
            'notification_unread' => in_array($changePlanRequest->id, $unreadRequestIds, true),
        ]);

        return Inertia::render('ServiceRequests/changePlan/Index', [
            'requests' => $changePlanRequests,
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
        ChangePlanRequest $changePlanRequest,
        ServiceRequestStatusPublisher $publisher,
    ): RedirectResponse {
        $validated = $request->validate([
            'status' => ['required', new Enum(RequestStatus::class)],
        ]);
        $status = ServiceRequestStatusPublisher::status($validated['status']);
        $previous = $changePlanRequest->status;

        activity(ActivityLogName::ChangePlanRequest->value)
            ->causedBy($request->user())
            ->performedOn($changePlanRequest)
            ->event(ActivityLogEvent::StatusUpdated->value)
            ->log($status->value);

        $changePlanRequest->update([
            'status' => $status,
            'admin_id' => $request->user()->id,
        ]);

        if ($previous !== $changePlanRequest->fresh()->status) {
            $publisher->publish(
                userId: (int) $changePlanRequest->user_id,
                type: 'change_plan',
                id: (int) $changePlanRequest->id,
                status: $changePlanRequest->status,
                ticketNumber: $changePlanRequest->ticket_number,
            );
        }

        return back()->with('success', 'change_plan.status_updated');
    }

    /**
     * @return array{total_requests: int, under_reviews_requests: int, approved_requests: int}
     */
    private function stats(string $status, string $serviceType): array
    {
        $requests = ChangePlanRequest::query()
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
            'total_requests' => (clone $requests)->count(),
            'under_reviews_requests' => (clone $requests)
                ->where('status', RequestStatus::UnderReview)
                ->count(),
            'approved_requests' => (clone $requests)->where('status', RequestStatus::Approved)->count(),
            'cancelled_requests' => (clone $requests)->where('status', RequestStatus::Cancelled)->count(),
        ];
    }
}
