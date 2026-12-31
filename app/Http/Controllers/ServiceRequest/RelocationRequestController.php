<?php

namespace App\Http\Controllers\ServiceRequest;

use App\Enums\ActivityLogEvent;

use App\Enums\ActivityLogName;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\RelocationRequest;
use App\Services\AdminNotification\AdminNotificationReadStatus;
use App\Services\ServiceRequest\ServiceRequestStatusPublisher;
use App\Support\StoresPublicImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Enum;
use Inertia\Inertia;
use Inertia\Response;

class RelocationRequestController extends Controller
{
    public function index(Request $request, AdminNotificationReadStatus $readStatus): Response
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $search = trim((string) $request->string('search'));
        $from = $filters['from'] ?? '';
        $to = $filters['to'] ?? '';
        $status = $request->has('status')
            ? ($request->string('status')->toString() === 'all'
                ? ''
                : $request->string('status')->toString())
            : RequestStatus::UnderReview->value;
        $openRequestId = $request->integer('open_request');

        $relocationRequests = RelocationRequest::query()
            ->with(['user:id,name,phone', 'admin:id,username'])
            ->when($openRequestId < 1 && $search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query
                        ->whereLike('ticket_number', '%' . $search . '%')
                        ->orWhereLike('contact_name', '%' . $search . '%')
                        ->orWhereLike('contact_phone', '%' . $search . '%')
                        ->orWhereHas('user', function ($user) use ($search): void {
                            $user->whereLike('name', '%' . $search . '%')->orWhereLike('phone', '%' . $search . '%');
                        })
                        ->orWhereLike('broadband_account_number', '%' . $search . '%');
                });
            })
            ->when(
                $openRequestId < 1 &&
                    $status !== '' &&
                    in_array($status, array_column(RequestStatus::cases(), 'value'), true),
                fn($query) => $query->where('status', $status),
            )
            ->when(
                $openRequestId < 1 && $from !== '',
                fn($query) => $query->whereDate('preferred_date', '>=', $from),
            )
            ->when(
                $openRequestId < 1 && $to !== '',
                fn($query) => $query->whereDate('preferred_date', '<=', $to),
            )
            ->when($openRequestId > 0, fn($query) => $query->whereKey($openRequestId))
            ->orderByDesc('created_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $unreadRequestIds = $readStatus->unreadReferenceIds(
            (int) $request->user()->getAuthIdentifier(),
            'relocation_request',
            $relocationRequests->getCollection()->pluck('id')->all(),
        );
        $relocationRequests->through(
            fn(RelocationRequest $relocationRequest): array => [
                ...$relocationRequest->toArray(),
                'image_url' => StoresPublicImage::url($relocationRequest->image_url),
                'notification_unread' => in_array($relocationRequest->id, $unreadRequestIds, true),
            ],
        );

        return Inertia::render('ServiceRequests/RelocationRequest/Index', [
            'requests' => $relocationRequests,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'from' => $from,
                'to' => $to,
            ],
            'statuses' => array_column(RequestStatus::cases(), 'value'),
            'stats' => $this->stats($status),
        ]);
    }

    public function updateStatus(
        Request $request,
        RelocationRequest $relocationRequest,
        ServiceRequestStatusPublisher $publisher,
    ): RedirectResponse {
        $validated = $request->validate([
            'status' => ['required', new Enum(RequestStatus::class)],
        ]);
        $status = ServiceRequestStatusPublisher::status($validated['status']);
        $previous = $relocationRequest->status;

        activity(ActivityLogName::RelocationRequest->value)
            ->causedBy($request->user())
            ->performedOn($relocationRequest)
            ->event(ActivityLogEvent::StatusUpdated->value)
            ->log($status->value);

        $relocationRequest->update([
            'status' => $status,
            'admin_id' => $request->user()->id,
        ]);

        if ($previous !== $relocationRequest->fresh()->status) {
            $publisher->publish(
                userId: (int) $relocationRequest->user_id,
                type: 'relocation',
                id: (int) $relocationRequest->id,
                status: $relocationRequest->status,
                ticketNumber: $relocationRequest->ticket_number,
            );
        }

        return back()->with('success', 'requests.status_updated');
    }

    private function stats(string $status): array
    {
        $requests = RelocationRequest::query()->when(
            $status !== '' && in_array($status, array_column(RequestStatus::cases(), 'value'), true),
            fn($query) => $query->where('status', $status),
        );

        return [
            'total_requests' => (clone $requests)->count(),
            'under_reviews_requests' => (clone $requests)->where('status', RequestStatus::UnderReview)->count(),
            'approved_requests' => (clone $requests)->where('status', RequestStatus::Approved)->count(),
            'cancelled_requests' => (clone $requests)->where('status', RequestStatus::Cancelled)->count(),
        ];
    }
}
