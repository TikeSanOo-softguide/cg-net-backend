<?php

namespace App\Http\Controllers\ServiceRequest;

use App\Enums\FailureType;
use App\Http\Controllers\Controller;
use App\Models\FailureReportQuestion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FailureReportQuestionController extends Controller
{
    private const CHOICE_FIELD_TYPES = ['select'];

    private const FIELD_TYPES = ['text', 'select'];

    private const SORTABLE_FIELDS = [
        'question' => 'question_en',
        'failure_type' => 'failure_type',
        'field_type' => 'field_type',
        'status' => 'is_active',
        'sort_order' => 'sort_order',
    ];

    public function index(Request $request): Response|JsonResponse
    {
        $failureTypeValues = array_column(FailureType::cases(), 'value');
        $filters = $request->validate([
            'failure_type' => ['nullable', 'string', Rule::in(['all', 'global', ...$failureTypeValues])],
            'search' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'sort' => ['nullable', 'string', Rule::in(array_keys(self::SORTABLE_FIELDS))],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $failureType = $filters['failure_type'] ?? 'all';
        $search = trim($filters['search'] ?? '');
        $from = $filters['from'] ?? '';
        $to = $filters['to'] ?? '';
        $sort = $filters['sort'] ?? 'sort_order';
        $direction = $filters['direction'] ?? 'asc';
        $perPage = (int) ($filters['per_page'] ?? 15);

        $query = FailureReportQuestion::query();
        if ($failureType === 'global') {
            $query->whereNull('failure_type');
        } elseif ($failureType !== 'all') {
            $query->where('failure_type', $failureType);
        }
        if ($search !== '') {
            $query->where(function (Builder $query) use ($search): void {
                $query
                    ->whereLike('question_en', '%'.$search.'%')
                    ->orWhereLike('question_my', '%'.$search.'%')
                    ->orWhereLike('question_zh', '%'.$search.'%');
            });
        }
        if ($from !== '') {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to !== '') {
            $query->whereDate('created_at', '<=', $to);
        }
        $query->orderBy(self::SORTABLE_FIELDS[$sort], $direction)->orderBy('id');

        $questions = $query->paginate($perPage)->withQueryString();
        $countsByFailureType = FailureReportQuestion::query()
            ->selectRaw('failure_type, COUNT(*) as count')
            ->groupBy('failure_type')
            ->orderBy('failure_type')
            ->get()
            ->map(fn ($row): array => [
                'failure_type' => $row->failure_type,
                'count' => (int) $row->count,
            ]);
        $payload = [
            'questions' => $questions,
            'counts_by_failure_type' => $countsByFailureType,
            'total_count' => FailureReportQuestion::query()->count(),
            'global_count' => FailureReportQuestion::query()->whereNull('failure_type')->count(),
            'filtered_count' => $questions->total(),
            'filters' => [
                'failure_type' => $failureType,
                'search' => $search,
                'from' => $from,
                'to' => $to,
                'sort' => $sort,
                'direction' => $direction,
                'per_page' => $perPage,
            ],
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('ServiceRequests/FailureQuestions/Index', $payload);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $this->validatedQuestion($request);
        $data = array_merge([
            'failure_type' => null,
            'field_type' => 'text',
            'options' => null,
            'is_required' => false,
            'sort_order' => null,
            'is_active' => true,
        ], $data);
        $question = DB::transaction(function () use ($data): FailureReportQuestion {
            if (! array_key_exists('sort_order', $data) || $data['sort_order'] === null) {
                $group = FailureReportQuestion::query();
                $data['sort_order'] = $this->nextSortOrder($group, $data['failure_type'] ?? null);
            }

            return FailureReportQuestion::query()->create($data);
        });

        if ($request->wantsJson()) {
            return response()->json(['data' => $question], 201);
        }

        return back()->with('success', 'failure_questions.created');
    }

    public function update(Request $request, FailureReportQuestion $question): JsonResponse|RedirectResponse
    {
        $data = $this->validatedQuestion($request);
        $question->update($data);

        if ($request->wantsJson()) {
            return response()->json(['data' => $question->refresh()]);
        }

        return back()->with('success', 'failure_questions.updated');
    }

    public function toggleActive(Request $request, FailureReportQuestion $question): JsonResponse|RedirectResponse
    {
        $question->update(['is_active' => ! $question->is_active]);
        $payload = [
            'id' => $question->id,
            'is_active' => $question->is_active,
        ];

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'data' => $payload]);
        }

        return back()->with('success', 'failure_questions.status_updated');
    }

    public function reorder(Request $request): JsonResponse|RedirectResponse
    {
        $failureTypeValues = array_column(FailureType::cases(), 'value');
        $validated = $request->validate([
            'failure_type' => ['sometimes', 'nullable', 'string', Rule::in(['global', ...$failureTypeValues])],
            'orders' => ['required', 'array', 'min:1'],
            'orders.*.id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('failure_report_questions', 'id')->whereNull('deleted_at'),
            ],
            'orders.*.sort_order' => ['required', 'integer', 'min:0'],
        ]);
        $failureType = ($validated['failure_type'] ?? null) === 'global' ? null : ($validated['failure_type'] ?? null);

        DB::transaction(function () use ($validated, $failureType): void {
            $ids = array_column($validated['orders'], 'id');
            $questions = FailureReportQuestion::query()->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');

            if ($questions->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'orders' => __('One or more questions are invalid or deleted.'),
                ]);
            }

            foreach ($validated['orders'] as $order) {
                $question = $questions->get($order['id']);
                if ($question->failure_type !== $failureType) {
                    throw ValidationException::withMessages([
                        'orders' => __('Questions must all belong to the selected failure type.'),
                    ]);
                }
            }

            foreach ($validated['orders'] as $order) {
                $questions->get($order['id'])->update(['sort_order' => $order['sort_order']]);
            }
        });

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'failure_questions.reordered');
    }

    public function destroy(Request $request, FailureReportQuestion $question): JsonResponse|RedirectResponse
    {
        $question->delete();

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'failure_questions.deleted');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedQuestion(Request $request): array
    {
        $fieldType = $request->input('field_type');
        $hasChoices = in_array($fieldType, self::CHOICE_FIELD_TYPES, true);
        $rules = [
            'failure_type' => ['sometimes', 'nullable', Rule::enum(FailureType::class)],
            'question_en' => ['required', 'string', 'max:255'],
            'question_my' => ['required', 'string', 'max:255'],
            'question_zh' => ['required', 'string', 'max:255'],
            'field_type' => ['required', 'string', Rule::in(self::FIELD_TYPES)],
            'options' => $hasChoices ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'is_required' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];

        if ($hasChoices) {
            $rules += [
                'options.*' => ['required', 'array:en,my,zh'],
                'options.*.en' => ['required', 'string', 'max:150'],
                'options.*.my' => ['required', 'string', 'max:150'],
                'options.*.zh' => ['required', 'string', 'max:150'],
            ];
        }

        $validator = Validator::make($request->all(), $rules);
        $validator->after(function ($validator) use ($request, $hasChoices): void {
            $options = $request->input('options');
            if (! $hasChoices && $options !== null && $options !== []) {
                $validator->errors()->add('options', __('Options are only supported for choice questions.'));
            }
        });

        $validated = $validator->validate();
        if (! $hasChoices) {
            $validated['options'] = null;
        }

        return $validated;
    }

    private function nextSortOrder(Builder $query, ?string $failureType): int
    {
        if ($failureType === null) {
            $query->whereNull('failure_type');
        } else {
            $query->where('failure_type', $failureType);
        }

        $maximum = $query->orderByDesc('sort_order')->lockForUpdate()->value('sort_order');

        return ($maximum ?? -1) + 1;
    }
}
