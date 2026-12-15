<?php

namespace App\Http\Controllers\Api\ServiceRequest;

use App\Enums\FailureType;
use App\Enums\MessageCode;
use App\Enums\RequestStatus;
use App\Enums\UserLogEvent;
use App\Events\ServiceRequestSubmitted;
use App\Http\Controllers\Controller;
use App\Http\Requests\ServiceRequest\CreateFailureReport;
use App\Http\Requests\ServiceRequest\UpdateFailureReport;
use App\Http\Resources\FailureReport\FailureReportResource;
use App\Models\FailureReport;
use App\Models\FailureReportQuestion;
use App\Services\Telegram\TelegramService;
use App\Support\ApiMessage;
use App\Support\GeneratesTicketNumber;
use App\Support\StoresPublicImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class FailureReportController extends Controller
{
    public function __construct(private TelegramService $telegram) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $failureReports = FailureReport::query()
            ->with('photos')
            ->where('user_id', $request->user()->id)
            ->whereNull('failure_reports.deleted_at')
            ->whereHas(
                'user',
                fn($query) => $query->whereColumn(
                    'users.broadband_account_number',
                    'failure_reports.broadband_account_number',
                ),
            )
            ->latest()
            ->get();

        return FailureReportResource::collection($failureReports);
    }

    public function questions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'failure_type' => ['sometimes', 'required', Rule::enum(FailureType::class)],
        ]);
        $failureType = $validated['failure_type'] ?? null;
        $questions = FailureReportQuestion::query()
            ->active()
            ->forFailureType($failureType)
            ->ordered()
            ->get([
                'id',
                'failure_type',
                'question_en',
                'question_my',
                'question_zh',
                'field_type',
                'options',
                'is_required',
                'sort_order',
            ]);

        return response()->json(['data' => $questions]);
    }

    public function show(Request $request, FailureReport $failureReport): FailureReportResource
    {
        $this->ensureOwner($request, $failureReport);
        return new FailureReportResource($failureReport);
    }

    public function store(CreateFailureReport $request): FailureReportResource
    {
        $failureReport = DB::transaction(function () use ($request) {
            $validated = $request->validated();
            $serviceType = $request->user()->service_type;
            $customAnswers = $this->customAnswers($request, $validated['failure_type']);

            $failureReport = FailureReport::query()->create([
                'user_id' => $request->user()->id,
                'service_type' => str_starts_with($serviceType ?? '', 'CG') ? 'CG Router' : $serviceType,
                'broadband_account_number' => $validated['broadband_account_number'],
                'failure_type' => $validated['failure_type'],
                'description' => $validated['description'],
                'custom_answers' => $customAnswers,
                'contact_name' => $validated['contact_name'],
                'contact_phone' => $validated['contact_phone'],
                'ticket_number' => GeneratesTicketNumber::next(
                    FailureReport::class,
                    'ticket_number',
                    'FLR' . now()->format('md'),
                ),
                'status' => 'under_review',
            ]);
            ServiceRequestSubmitted::dispatch('failure_report', $failureReport->id);

            foreach ($request->file('photos', []) as $photo) {
                $imageUrl = StoresPublicImage::store($photo, 'service-request/failure-reports');

                $failureReport->photos()->create([
                    'image_url' => $imageUrl,
                ]);
            }

            $this->logActivity($request, UserLogEvent::CreateFailureReport, [
                'failure_report_id' => $failureReport->id,
                'failure_type' => $failureReport->failure_type,
            ]);

            return $failureReport;
        });

        $failureReport->load('user');
        $this->sendTelegramStatusNotification($failureReport, '🛠️ NEW FAILURE REPORT');

        return (new FailureReportResource($failureReport->load('photos')))->additional(
            ApiMessage::attach(MessageCode::ReqSubmitted),
        );
    }

    public function update(UpdateFailureReport $request, FailureReport $failureReport): FailureReportResource
    {
        $this->ensureOwner($request, $failureReport);
        $failureReport = DB::transaction(function () use ($request, $failureReport) {
            $validated = $request->validated();
            $updates = [
                'broadband_account_number' =>
                    $validated['broadband_account_number'] ?? $failureReport->broadband_account_number,
                'failure_type' => $validated['failure_type'],
                'description' => $validated['description'],
                'contact_name' => $validated['contact_name'],
                'contact_phone' => $validated['contact_phone'],
            ];
            if (array_key_exists('custom_answers', $validated)) {
                $updates['custom_answers'] = $this->customAnswers($request, $validated['failure_type']);
            }
            $failureReport->update($updates);

            if ($request->hasFile('photos')) {
                $photos = $request->file('photos');
                $existingPhotos = $failureReport->photos()->get();
                foreach ($photos as $index => $photo) {
                    $existingPhoto = $existingPhotos->get($index);
                    $imageUrl = StoresPublicImage::store(
                        $photo,
                        'service-request/failure-reports',
                        $existingPhoto?->image_url,
                    );
                    if ($existingPhoto) {
                        $existingPhoto->update([
                            'image_url' => $imageUrl,
                        ]);
                    } else {
                        $failureReport->photos()->create([
                            'image_url' => $imageUrl,
                        ]);
                    }
                }

                foreach ($existingPhotos->slice(count($photos)) as $existingPhoto) {
                    StoresPublicImage::delete($existingPhoto->image_url);
                    $existingPhoto->delete();
                }
            }

            $this->logActivity($request, UserLogEvent::UpdateFailureReport, [
                'failure_report_id' => $failureReport->id,
            ]);
            return $failureReport;
        });

        $failureReport->load('user');
        $this->sendTelegramStatusNotification($failureReport, '🔄 FAILURE REPORT UPDATED');

        return (new FailureReportResource($failureReport->load('photos')))->additional(
            ApiMessage::attach(MessageCode::ReqUpdated),
        );
    }

    public function cancel(Request $request, FailureReport $failureReport): FailureReportResource
    {
        $this->ensureOwner($request, $failureReport);
        $this->ensureUnderReview($failureReport);
        $failureReport->update([
            'status' => RequestStatus::Cancelled,
        ]);

        $this->logActivity($request, UserLogEvent::CancelFailureReport, [
            'failure_report_id' => $failureReport->id,
        ]);

        $failureReport->refresh()->load('user');
        $this->sendTelegramStatusNotification($failureReport, '🚫 FAILURE REPORT CANCELLED');

        return (new FailureReportResource($failureReport->load('photos')))->additional(
            ApiMessage::attach(MessageCode::ReqCancelled),
        );
    }

    public function destroy(Request $request, FailureReport $failureReport): Response
    {
        $this->ensureOwner($request, $failureReport);
        DB::transaction(function () use ($failureReport) {
            foreach ($failureReport->photos as $photo) {
                StoresPublicImage::delete($photo->image_url);
                $photo->delete();
            }
            foreach ($failureReport->custom_answers ?? [] as $answer) {
                if (($answer['field_type'] ?? null) === 'image' && is_string($answer['answer'] ?? null)) {
                    StoresPublicImage::delete($answer['answer']);
                }
            }
            $failureReport->delete();
        });

        $this->logActivity($request, UserLogEvent::DeleteFailureReport, [
            'failure_report_id' => $failureReport->id,
        ]);
        return response()->noContent();
    }

    private function ensureOwner(Request $request, FailureReport $failureReport): void
    {
        if ($failureReport->user_id !== $request->user()->id) {
            throw new AccessDeniedHttpException();
        }
    }

    private function ensureUnderReview(FailureReport $failureReport): void
    {
        abort_unless($failureReport->status === RequestStatus::UnderReview, 409);
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function customAnswers(Request $request, string $failureType): ?array
    {
        if (!array_key_exists('custom_answers', $request->all())) {
            return null;
        }

        $answers = $request->all()['custom_answers'] ?? [];
        $submittedIds = array_column($answers, 'question_id');
        $questions = FailureReportQuestion::query()
            ->active()
            ->forFailureType($failureType)
            ->whereIn('id', $submittedIds)
            ->ordered()
            ->get()
            ->keyBy('id');
        $errors = [];
        $localizedAnswers = [];

        foreach ($answers as $index => $item) {
            $question = $questions->get($item['question_id']);
            if (!$question) {
                $errors["custom_answers.{$index}.question_id"] =
                    'This question is unavailable for the selected failure type.';

                continue;
            }

            $answer = $item['answer'] ?? null;
            if ($question->is_required && ($answer === null || $answer === '' || $answer === [])) {
                $errors["custom_answers.{$index}.answer"] = 'An answer is required.';

                continue;
            }
            if ($answer === null || $answer === '') {
                continue;
            }

            if ($question->field_type === 'text') {
                if (!is_string($answer) || mb_strlen($answer) > 5000) {
                    $errors["custom_answers.{$index}.answer"] = 'The answer must be text with at most 5000 characters.';
                }
            } elseif ($question->field_type === 'select') {
                $selectedValues = is_array($answer) ? $answer : [$answer];
                $selectedOptions = [];

                foreach ($selectedValues as $selectedValue) {
                    $selectedOption = collect($question->options ?? [])->first(
                        fn(mixed $option): bool => is_string($selectedValue) &&
                            is_array($option) &&
                            in_array($selectedValue, array_filter($option, 'is_string'), true),
                    );

                    if (!is_array($selectedOption)) {
                        $errors["custom_answers.{$index}.answer"] = 'Select a valid option.';

                        break;
                    }

                    $selectedOptions[] = $selectedOption;
                }

                if (isset($errors["custom_answers.{$index}.answer"])) {
                    continue;
                }

                foreach (['en', 'my', 'zh'] as $locale) {
                    $translated = array_map(fn(array $option): string => $option[$locale], $selectedOptions);
                    $localizedAnswers[$index][$locale] = is_array($answer) ? $translated : $translated[0] ?? null;
                }

                if (!is_string($answer) && !is_array($answer)) {
                    $errors["custom_answers.{$index}.answer"] = 'Select a valid option.';
                }
            }
        }

        $providedQuestionIds = array_map('intval', $submittedIds);
        foreach (
            FailureReportQuestion::query()
                ->active()
                ->forFailureType($failureType)
                ->where('is_required', true)
                ->whereNotIn('id', $providedQuestionIds)
                ->get(['id'])
            as $requiredQuestion
        ) {
            $errors['custom_answers'] = 'All required questions must be answered.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return array_map(
            function (array $item, int $index) use ($questions, $localizedAnswers): array {
                $question = $questions->get($item['question_id']);
                $normalized = [
                    'question_id' => $question->id,
                    'question_en' => $question->question_en,
                    'question_my' => $question->question_my,
                    'question_zh' => $question->question_zh,
                    'field_type' => $question->field_type,
                    'answer' => $item['answer'] ?? null,
                ];

                foreach ($localizedAnswers[$index] ?? [] as $locale => $localizedAnswer) {
                    $normalized["answer_{$locale}"] = $localizedAnswer;
                }

                return $normalized;
            },
            $answers,
            array_keys($answers),
        );
    }

    private function sendTelegramStatusNotification(FailureReport $failureReport, string $title): void
    {
        $fields = [
            '• Ticket' => $failureReport->ticket_number,
            '• Account' => $failureReport->broadband_account_number,
            '• Customer' => $failureReport->user?->name ?? 'Customer',
            '• Phone' => $failureReport->contact_phone,
            '• Failure' => $failureReport->failure_type->value,
            '• Note' => $failureReport->description,
            '• Status' => $failureReport->status->value,
        ];
        $message = "<b>{$title}</b>\n\n";

        foreach ($fields as $label => $value) {
            $message .= $label . ': ' . htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "\n";
        }

        try {
            $this->telegram->sendMessage($message);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
