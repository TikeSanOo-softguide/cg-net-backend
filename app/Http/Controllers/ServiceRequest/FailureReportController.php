<?php

namespace App\Http\Controllers\ServiceRequest;

use App\Enums\ActivityLogEvent;

use App\Enums\ActivityLogName;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\FailureReport;
use App\Models\FailureType;
use App\Services\AdminNotification\AdminNotificationReadStatus;
use App\Services\ServiceRequest\ServiceRequestStatusPublisher;
use App\Support\FailureTypeCode;
use App\Support\StoresPublicImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FailureReportController extends Controller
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
        $status = $request->has('status')
            ? ($request->string('status')->toString() === 'all'
                ? ''
                : $request->string('status')->toString())
            : RequestStatus::UnderReview->value;
        $openRequestId = $request->integer('open_request');

        $sort = $request->string('sort')->toString();
        $direction = $request->string('direction')->toString() === 'asc' ? 'asc' : 'desc';
        $sortable = ['ticket_number', 'contact_name', 'contact_phone', 'failure_type', 'status', 'created_at'];

        if (!in_array($sort, $sortable, true)) {
            $sort = 'created_at';
        }

        $reports = FailureReport::query()
            ->with(['user:id,name,phone', 'photos:id,failure_report_id,image_url', 'admin:id,username'])
            ->when($openRequestId < 1 && $search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query
                        ->whereLike('ticket_number', '%' . $search . '%')
                        ->orWhereLike('contact_name', '%' . $search . '%')
                        ->orWhereLike('contact_phone', '%' . $search . '%')
                        ->orWhereLike('broadband_account_number', '%' . $search . '%')
                        ->orWhereHas('user', function ($query) use ($search): void {
                            $query->whereLike('name', '%' . $search . '%')->orWhereLike('phone', '%' . $search . '%');
                        });
                });
            })
            ->when(
                $openRequestId < 1 &&
                    $status !== '' &&
                    in_array($status, array_column(RequestStatus::cases(), 'value'), true),
                fn($query) => $query->where('status', $status),
            )
            ->when($openRequestId < 1 && $from !== '', fn($query) => $query->whereDate('created_at', '>=', $from))
            ->when($openRequestId < 1 && $to !== '', fn($query) => $query->whereDate('created_at', '<=', $to))
            ->when($openRequestId > 0, fn($query) => $query->whereKey($openRequestId))
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString();

        $unreadReportIds = $readStatus->unreadReferenceIds(
            (int) $request->user()->getAuthIdentifier(),
            'failure_report',
            $reports->getCollection()->pluck('id')->all(),
        );
        $failureTypes = FailureType::withTrashed()
            ->whereIn(
                'code',
                $reports
                    ->getCollection()
                    ->pluck('failure_type')
                    ->map(fn(string $code): string => FailureTypeCode::canonical($code))
                    ->unique(),
            )
            ->get()
            ->keyBy('code');
        $reports->through(function (FailureReport $report) use ($failureTypes, $unreadReportIds): array {
            $failureType = $failureTypes->get(FailureTypeCode::canonical($report->failure_type));

            return [
                'id' => $report->id,
                'notification_unread' => in_array($report->id, $unreadReportIds, true),
                'ticket_number' => $report->ticket_number,
                'customer_name' => $report->user?->name ?? '—',
                'customer_phone' => $report->user?->phone ?? '—',
                'service_type' => $report->service_type ?? '—',
                'broadband_account_number' => $report->broadband_account_number ?? '—',
                'account_customer' => $report->user?->name ?? '—',
                'failure_type' => $report->failure_type,
                'failure_type_names' => [
                    'en' => $failureType?->name_en,
                    'my' => $failureType?->name_my,
                    'zh' => $failureType?->name_zh,
                ],
                'contact_name' => $report->contact_name,
                'contact_phone' => $report->contact_phone,
                'description' => $report->description,
                'status' => $report->status->value,
                'created_at' => $report->created_at?->toDateString(),
                'admin_name' => $report->admin?->username,
                'photos' => $report->photos
                    ->map(
                        fn($photo) => [
                            'id' => $photo->id,
                            'image_url' => Str::startsWith($photo->image_url, ['http://', 'https://'])
                                ? $photo->image_url
                                : StoresPublicImage::url($photo->image_url),
                            'label' => $photo->label ?? null,
                        ],
                    )
                    ->all(),
            ];
        });

        return Inertia::render('ServiceRequests/Failures/Index', [
            'reports' => $reports,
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
        FailureReport $failureReport,
        ServiceRequestStatusPublisher $publisher,
    ): RedirectResponse {
        $status = ServiceRequestStatusPublisher::status(
            $request->validate([
                'status' => ['required', Rule::enum(RequestStatus::class)],
            ])['status'],
        );
        $previous = $failureReport->status;

        if ($previous !== $status) {
            $failureReport->update(['status' => $status]);
            $publisher->publish(
                userId: (int) $failureReport->user_id,
                type: 'failure_report',
                id: (int) $failureReport->id,
                status: $status,
                ticketNumber: $failureReport->ticket_number,
            );
        }

        activity(ActivityLogName::FailureReport->value)
            ->causedBy($request->user())
            ->performedOn($failureReport)
            ->event(ActivityLogEvent::StatusUpdated->value)
            ->log($status->value);

        return back()->with('success', 'requests.status_updated');
    }

    private function stats(string $status): array
    {
        $reports = FailureReport::query()->when(
            $status !== '' && in_array($status, array_column(RequestStatus::cases(), 'value'), true),
            fn($query) => $query->where('status', $status),
        );

        return [
            'total_requests' => (clone $reports)->count(),
            'under_reviews_requests' => (clone $reports)->where('status', RequestStatus::UnderReview)->count(),
            'approved_requests' => (clone $reports)->where('status', RequestStatus::Approved)->count(),
            'cancelled_requests' => (clone $reports)->where('status', RequestStatus::Cancelled)->count(),
        ];
    }
}
