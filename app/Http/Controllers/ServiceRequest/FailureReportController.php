<?php

namespace App\Http\Controllers\ServiceRequest;

use App\Enums\ActivityLogEvent;

use App\Enums\ActivityLogName;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\FailureReport;
use App\Models\FailureReportQuestion;
use App\Services\AdminNotification\AdminNotificationReadStatus;
use App\Services\ServiceRequest\ServiceRequestStatusPublisher;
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
            ->when($openRequestId > 0, fn($query) => $query->whereKey($openRequestId))
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString();

        $unreadReportIds = $readStatus->unreadReferenceIds(
            (int) $request->user()->getAuthIdentifier(),
            'failure_report',
            $reports->getCollection()->pluck('id')->all(),
        );
        $questionIds = $reports
            ->getCollection()
            ->flatMap(fn(FailureReport $report) => collect($report->custom_answers ?? [])->pluck('question_id'))
            ->filter()
            ->unique()
            ->values();
        $questionsById = FailureReportQuestion::withTrashed()->whereIn('id', $questionIds)->get()->keyBy('id');

        $reports->through(
            fn(FailureReport $report) => [
                'id' => $report->id,
                'notification_unread' => in_array($report->id, $unreadReportIds, true),
                'ticket_number' => $report->ticket_number,
                'customer_name' => $report->user?->name ?? '—',
                'customer_phone' => $report->user?->phone ?? '—',
                'service_type' => $report->service_type ?? '—',
                'broadband_account_number' => $report->broadband_account_number ?? '—',
                'account_customer' => $report->user?->name ?? '—',
                'failure_type' => $report->failure_type->value,
                'custom_answers' => collect($report->custom_answers ?? [])
                    ->map(function (array $answer) use ($questionsById): array {
                        $question = $questionsById->get($answer['question_id'] ?? null);
                        if ($question) {
                            $answer['question_en'] = $question->question_en;
                            $answer['question_my'] = $question->question_my;
                            $answer['question_zh'] = $question->question_zh;
                            $answer['field_type'] = $question->field_type;

                            if ($question->field_type === 'select') {
                                $rawAnswer = $answer['answer'] ?? null;
                                $selectedValues = is_array($rawAnswer) ? $rawAnswer : [$rawAnswer];
                                $selectedOptions = collect($selectedValues)->map(function (mixed $selectedValue) use (
                                    $question,
                                ): ?array {
                                    if (!is_string($selectedValue)) {
                                        return null;
                                    }

                                    $option = collect($question->options ?? [])->first(
                                        fn(mixed $option): bool => is_array($option) &&
                                            in_array($selectedValue, array_filter($option, 'is_string'), true),
                                    );

                                    return is_array($option) ? $option : null;
                                });

                                if (
                                    $selectedOptions->isNotEmpty() &&
                                    $selectedOptions->every(fn(?array $option) => $option !== null)
                                ) {
                                    foreach (['en', 'my', 'zh'] as $locale) {
                                        $localized = $selectedOptions
                                            ->map(fn(array $option) => $option[$locale] ?? null)
                                            ->filter(fn(mixed $label): bool => is_string($label))
                                            ->values()
                                            ->all();
                                        $answer['answer_' . $locale] = is_array($rawAnswer)
                                            ? $localized
                                            : $localized[0] ?? null;
                                    }
                                }
                            }
                        }

                        if (
                            ($answer['field_type'] ?? null) === 'image' &&
                            is_string($answer['answer'] ?? null) &&
                            !Str::startsWith($answer['answer'], ['http://', 'https://'])
                        ) {
                            $answer['answer'] = StoresPublicImage::url($answer['answer']);
                        }

                        return $answer;
                    })
                    ->values(),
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
            ],
        );

        return Inertia::render('ServiceRequests/Failures/Index', [
            'reports' => $reports,
            'filters' => [
                'search' => $search,
                'status' => $status,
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
