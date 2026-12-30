<?php

namespace App\Http\Controllers\ServiceRequest;

use App\Http\Controllers\Controller;
use App\Models\FailureReport;
use App\Models\FailureType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FailureTypeController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'sort' => ['nullable', 'string', Rule::in(['sort_order', 'created_at'])],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
        ]);
        $search = trim($filters['search'] ?? '');
        $from = $filters['from'] ?? '';
        $to = $filters['to'] ?? '';
        $sort = $filters['sort'] ?? 'sort_order';
        $direction = $filters['direction'] ?? 'asc';
        $types = FailureType::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query
                        ->whereLike('code', '%' . $search . '%')
                        ->orWhereLike('name_en', '%' . $search . '%')
                        ->orWhereLike('name_my', '%' . $search . '%')
                        ->orWhereLike('name_zh', '%' . $search . '%');
                });
            })
            ->when($from !== '', fn($query) => $query->whereDate('created_at', '>=', $from))
            ->when($to !== '', fn($query) => $query->whereDate('created_at', '<=', $to))
            ->orderBy($sort, $direction)
            ->orderBy('id')
            ->get();
        $payload = [
            'failureTypes' => $types,
            'filters' => [
                'search' => $search,
                'from' => $from,
                'to' => $to,
                'sort' => $sort,
                'direction' => $direction,
            ],
        ];

        if ($request->wantsJson()) {
            return response()->json(['data' => $types, 'filters' => $payload['filters']]);
        }

        return Inertia::render('ServiceRequests/FailureTypes/Index', $payload);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $input = $request->all();
        $providedCode = trim((string) ($input['code'] ?? ''));
        $nameForCode = Str::ascii(Str::lower(trim((string) ($input['name_en'] ?? ''))));
        $generatedCode = preg_replace('/[^a-z0-9]+/', '_', $nameForCode) ?? '';
        $generatedCode = trim(substr($generatedCode, 0, 24), '_');
        $input['code'] =
            $providedCode !== '' ? $providedCode : ($generatedCode !== '' ? $generatedCode : 'failure_type');
        $data = Validator::make($input, [
            'code' => [
                'required',
                'string',
                'max:24',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('failure_types', 'code')->whereNull('deleted_at'),
            ],
            'name_en' => ['required', 'string', 'max:100'],
            'name_my' => ['required', 'string', 'max:100'],
            'name_zh' => ['required', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ])->validate();
        $data['sort_order'] ??= 0;
        $failureType = FailureType::query()->create($data);

        if ($request->wantsJson()) {
            return response()->json(['data' => $failureType], 201);
        }

        return back()->with('success', 'failure_types.created');
    }

    public function update(Request $request, FailureType $failureType): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:100'],
            'name_my' => ['required', 'string', 'max:100'],
            'name_zh' => ['required', 'string', 'max:100'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:9999'],
        ]);
        $failureType->update($data);

        if ($request->wantsJson()) {
            return response()->json(['data' => $failureType->refresh()]);
        }

        return back()->with('success', 'failure_types.updated');
    }

    public function reorder(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'orders' => ['required', 'array', 'min:1'],
            'orders.*.id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('failure_types', 'id')->whereNull('deleted_at'),
            ],
            'orders.*.sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
        ]);

        DB::transaction(function () use ($validated): void {
            $ids = array_column($validated['orders'], 'id');
            $types = FailureType::query()->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');

            if ($types->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'orders' => 'One or more failure types are unavailable.',
                ]);
            }

            foreach ($validated['orders'] as $order) {
                $types->get($order['id'])->update(['sort_order' => $order['sort_order']]);
            }
        });

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'failure_types.reordered');
    }

    public function destroy(Request $request, FailureType $failureType): JsonResponse|RedirectResponse
    {
        if (FailureReport::withTrashed()->where('failure_type', $failureType->code)->exists()) {
            if ($request->wantsJson()) {
                return response()->json(['message' => __('failure_types.in_use')], 422);
            }

            return back()->withErrors(['delete' => 'failure_types.in_use']);
        }

        $failureType->delete();

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'failure_types.deleted');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('failure_types', 'id')->whereNull('deleted_at'),
            ],
        ]);

        $result = DB::transaction(function () use ($validated): array {
            $failureTypes = FailureType::query()->whereIn('id', $validated['ids'])->lockForUpdate()->get();

            if ($failureTypes->count() !== count($validated['ids'])) {
                throw ValidationException::withMessages([
                    'ids' => 'One or more failure types are unavailable.',
                ]);
            }

            $inUseCodes = FailureReport::withTrashed()
                ->whereIn('failure_type', $failureTypes->pluck('code'))
                ->distinct()
                ->pluck('failure_type');
            $deletableTypes = $failureTypes->reject(
                fn(FailureType $failureType) => $inUseCodes->contains($failureType->code),
            );
            $deletableTypes->each->delete();

            return [
                'deleted_count' => $deletableTypes->count(),
            ];
        });

        if ($result['deleted_count'] === 0) {
            return back()->with('error', 'failure_types.bulk_in_use');
        }

        return back()->with('success', 'failure_types.bulk_deleted');
    }
}
