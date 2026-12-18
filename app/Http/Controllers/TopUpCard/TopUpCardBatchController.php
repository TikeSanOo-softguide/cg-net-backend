<?php

namespace App\Http\Controllers\TopUpCard;

use App\Enums\ActivityLogEvent;
use App\Enums\ActivityLogName;
use App\Enums\BatchStatus;
use App\Enums\TopUpCardStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ImportGeneratedTopUpCardsJob;
use App\Models\Admin;
use App\Models\Batch;
use App\Models\Office;
use App\Models\TopUpCard;
use App\Support\AppPermissions;
use App\Support\CsvImportException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class TopUpCardBatchController extends Controller
{
    public function cardImport(Request $request): Response
    {
        $request->validate([
            'import_from' => ['nullable', 'date_format:Y-m-d'],
            'import_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:import_from'],
        ]);

        $batch = $request->has('batch')
            ? $request->string('batch')->toString()
            : (string) $request->session()->get('top_up_card_office_batch', '');
        $status = $request->string('status')->toString();
        $batchStatus = BatchStatus::tryFrom($status);
        $canViewPins = $this->canViewPins($request);
        $cardFilters = $this->cardHistoryFilters($request, $batch);
        $selectedBatch = null;
        $cardPage = null;
        $cardAmounts = [];
        $cardOffices = [];
        $cardStats = [
            'total_cards' => 0,
            'pending_cards' => 0,
            'active_cards' => 0,
            'used_cards' => 0,
            'expired_cards' => 0,
            'blocked_cards' => 0,
            'total_value' => 0,
            'pending_value' => 0,
            'active_value' => 0,
            'used_value' => 0,
            'expired_value' => 0,
            'blocked_value' => 0,
        ];
        if ($request->string('cards')->toString() === 'all') {
            abort_unless(ctype_digit($batch), 404);
            $selectedBatch = Batch::query()->findOrFail((int) $batch);
            $statsQuery = $selectedBatch
                ->topUpCards()
                ->when($cardFilters['search'] !== '', function ($query) use ($cardFilters): void {
                    $query->whereLike('serial_no', '%' . $cardFilters['search'] . '%');
                })
                ->when($cardFilters['status'] !== '', function ($query) use ($cardFilters): void {
                    $query->whereEffectiveStatus(TopUpCardStatus::from($cardFilters['status']));
                })
                ->when($cardFilters['amount'] !== '' && is_numeric($cardFilters['amount']), function ($query) use (
                    $cardFilters,
                ): void {
                    $query->where('amount', $cardFilters['amount']);
                })
                ->when(ctype_digit($cardFilters['office']), function ($query) use ($cardFilters): void {
                    $query->where('office_id', (int) $cardFilters['office']);
                })
                ->when($cardFilters['from'] !== '', function ($query) use ($cardFilters): void {
                    $query->whereDate('created_at', '>=', $cardFilters['from']);
                })
                ->when($cardFilters['to'] !== '', function ($query) use ($cardFilters): void {
                    $query->whereDate('created_at', '<=', $cardFilters['to']);
                });

            $cardQuery = (clone $statsQuery)
                ->select([
                    'id',
                    'serial_no',
                    'pin_encrypted',
                    'amount',
                    'status',
                    'activated_at',
                    'expires_at',
                    'redeemed_at',
                    'redeemed_by',
                    'office_id',
                    'created_at',
                ])
                ->with(['redeemedBy:id,name', 'office:id,name_en,name_mm,name_zh,cd'])
                ->orderBy($cardFilters['sort'], $cardFilters['direction']);

            $cardPage = $cardQuery
                ->paginate(15, ['*'], 'card_page')
                ->withQueryString()
                ->through(
                    fn(TopUpCard $card): array => [
                        'id' => $card->id,
                        'serial_no' => $card->serial_no,
                        'pin' =>
                            $canViewPins && $card->pin_encrypted !== null
                                ? Crypt::decryptString($card->pin_encrypted)
                                : null,
                        'amount' => $card->amount,
                        'status' => $card->effectiveStatus()->value,
                        'activated_at' => $card->activated_at?->toDateString(),
                        'expires_at' => $card->expires_at?->toDateString(),
                        'redeemed_at' => $card->redeemed_at?->toIso8601String(),
                        'redeemed_by' => $card->redeemedBy?->name,
                        'office' => $card->office
                            ? [
                                'name' => $card->office->localizedName(),
                                'code' => (string) $card->office->cd,
                            ]
                            : null,
                    ],
                );

            $cardAmounts = $selectedBatch
                ->topUpCards()
                ->select('amount')
                ->distinct()
                ->orderBy('amount')
                ->pluck('amount')
                ->map(fn($amount): int => (int) $amount)
                ->all();

            $cardOffices = Office::query()
                ->whereIn('id', $selectedBatch->topUpCards()->select('office_id')->distinct())
                ->select(['id', 'name_en', 'name_mm', 'name_zh', 'cd'])
                ->orderBy('name_en')
                ->get()
                ->map(
                    fn(Office $office): array => [
                        'id' => (int) $office->id,
                        'name' => $office->localizedName(),
                        'code' => (string) $office->cd,
                    ],
                )
                ->all();

            $cardStats = [
                'total_cards' => (clone $statsQuery)->count(),
                'total_value' => (int) (clone $statsQuery)->sum('amount'),
                'pending_cards' => (clone $statsQuery)->whereEffectiveStatus(TopUpCardStatus::Pending)->count(),
                'active_cards' => (clone $statsQuery)->whereEffectiveStatus(TopUpCardStatus::Active)->count(),
                'used_cards' => (clone $statsQuery)->whereEffectiveStatus(TopUpCardStatus::Used)->count(),
                'expired_cards' => (clone $statsQuery)->whereEffectiveStatus(TopUpCardStatus::Expired)->count(),
                'blocked_cards' => (clone $statsQuery)->whereEffectiveStatus(TopUpCardStatus::Blocked)->count(),
                'pending_value' => (int) (clone $statsQuery)->whereEffectiveStatus(TopUpCardStatus::Pending)->sum('amount'),
                'active_value' => (int) (clone $statsQuery)->whereEffectiveStatus(TopUpCardStatus::Active)->sum('amount'),
                'used_value' => (int) (clone $statsQuery)->whereEffectiveStatus(TopUpCardStatus::Used)->sum('amount'),
                'expired_value' => (int) (clone $statsQuery)->whereEffectiveStatus(TopUpCardStatus::Expired)->sum('amount'),
                'blocked_value' => (int) (clone $statsQuery)->whereEffectiveStatus(TopUpCardStatus::Blocked)->sum('amount'),
            ];
        }

        $batchPage = Batch::query()
            ->when($batchStatus, fn($query) => $query->whereEffectiveStatus($batchStatus))
            ->when($batch !== '' && is_numeric($batch), fn($query) => $query->whereKey((int) $batch))
            ->when(
                $request->string('import_from')->toString() !== '',
                fn($query) => $query->whereDate('created_at', '>=', $request->string('import_from')->toString()),
            )
            ->when(
                $request->string('import_to')->toString() !== '',
                fn($query) => $query->whereDate('created_at', '<=', $request->string('import_to')->toString()),
            )
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(
                fn(Batch $batch) => [
                    'id' => $batch->id,
                    'batch_no' => $batch->batch_no,
                    'total_value' => $batch->total_value,
                    'quantity' => $batch->quantity,
                    'status' => $batch->effectiveStatus()->value,
                    'imported_at' => $batch->created_at?->toDateString(),
                    'expires_at' => $batch->expires_at?->toDateString(),
                ],
            );

        $batches = Batch::query()
            ->select(['id', 'batch_no', 'expires_at'])
            ->latest('id')
            ->get()
            ->map(fn(Batch $batch) => ['id' => $batch->id, 'batch_no' => $batch->batch_no]);

        return Inertia::render('TopUpCards/CardImport', [
            'batchPage' => $batchPage,
            'batches' => $batches,
            'cardPage' => $cardPage,
            'selectedBatch' => $selectedBatch
                ? [
                    'id' => $selectedBatch->id,
                    'batch_no' => $selectedBatch->batch_no,
                    'quantity' => $selectedBatch->quantity,
                    'total_value' => $selectedBatch->total_value,
                    'status' => $selectedBatch->status->value,
                    'expires_at' => $selectedBatch->expires_at?->toDateString(),
                ]
                : null,
            'cardFilters' => $cardFilters,
            'cardAmounts' => $cardAmounts,
            'cardOffices' => $cardOffices,
            'cardStats' => $cardStats,
            'canViewPins' => $canViewPins,
            'returnFilters' => [
                'batch' =>
                    $request->string('return_batch')->toString() === 'all'
                        ? ''
                        : $request->string('return_batch')->toString(),
                'status' =>
                    $request->string('return_status')->toString() === 'all'
                        ? ''
                        : $request->string('return_status')->toString(),
                'import_from' => $request->string('return_import_from')->toString(),
                'import_to' => $request->string('return_import_to')->toString(),
            ],
            'importProgress' => $this->importProgress($request),
            'filters' => [
                'batch' => $batch,
                'status' => $status,
                'import_from' => $request->string('import_from')->toString(),
                'import_to' => $request->string('import_to')->toString(),
            ],
        ]);
    }

    /**
     * @return array{search: string, status: string, amount: string, office: string, batch: string, from: string, to: string, sort: string, direction: string}
     */
    private function cardHistoryFilters(Request $request, string $batch): array
    {
        $status = $request->string('status')->toString();
        $sort = $request->string('sort')->toString();

        return [
            'search' => trim($request->string('search')->toString()),
            'status' => in_array($status, array_column(TopUpCardStatus::cases(), 'value'), true) ? $status : '',
            'amount' => $request->string('amount')->toString(),
            'office' => $request->string('office')->toString(),
            'batch' => $batch,
            'from' => $request->string('from')->toString(),
            'to' => $request->string('to')->toString(),
            'sort' => in_array($sort, ['serial_no', 'amount', 'status', 'created_at'], true) ? $sort : 'created_at',
            'direction' => $request->string('direction')->toString() === 'asc' ? 'asc' : 'desc',
        ];
    }

    private function canViewPins(Request $request): bool
    {
        $admin = $request->user();

        return $admin instanceof Admin && $admin->can(AppPermissions::TopUpCardViewPin);
    }

    public function blockBatch(Request $request, Batch $batch): RedirectResponse
    {
        $blockedBatch = DB::transaction(function () use ($batch): ?Batch {
            $lockedBatch = Batch::query()->lockForUpdate()->findOrFail($batch->id);
            $batchWasAlreadyBlocked = $lockedBatch->status === BatchStatus::Blocked;

            abort_unless($batchWasAlreadyBlocked || $lockedBatch->status === BatchStatus::Active, 409);

            $updatedCards = $lockedBatch
                ->topUpCards()
                ->whereIn('status', [TopUpCardStatus::Pending->value, TopUpCardStatus::Active->value])
                ->whereNull('redeemed_at')
                ->whereNull('redeemed_by')
                ->whereNull('ledger_transaction_id')
                ->update(['status' => TopUpCardStatus::Blocked->value]);

            if ($batchWasAlreadyBlocked) {
                return $updatedCards > 0 ? $lockedBatch : null;
            }

            $lockedBatch->update(['status' => BatchStatus::Blocked]);

            return $lockedBatch;
        });

        if ($blockedBatch instanceof Batch) {
            activity(ActivityLogName::TopUpCardBatchImport->value)
                ->causedBy($request->user())
                ->performedOn($blockedBatch)
                ->event(ActivityLogEvent::StatusChanged->value)
                ->log('top_up_cards_batch_blocked');
        }

        return back()->with('success', 'status.blocked');
    }

    public function activateBatch(Request $request, Batch $batch): RedirectResponse
    {
        $activatedBatch = DB::transaction(function () use ($batch): ?Batch {
            $lockedBatch = Batch::query()->lockForUpdate()->findOrFail($batch->id);

            if ($lockedBatch->status === BatchStatus::Active) {
                return null;
            }

            abort_unless($lockedBatch->status === BatchStatus::Pending, 409);

            $activationDate = now()->startOfDay();
            $activatedAt = $activationDate->toDateString();
            $expiresAt = $activationDate->copy()->addYears(2)->toDateString();
            $activatedCards = $lockedBatch
                ->topUpCards()
                ->where('status', TopUpCardStatus::Pending)
                ->update([
                    'status' => TopUpCardStatus::Active->value,
                    'activated_at' => $activatedAt,
                    'expires_at' => $expiresAt,
                    'updated_at' => now(),
                ]);

            abort_unless($activatedCards > 0, 409);

            $lockedBatch->update(['status' => BatchStatus::Active, 'expires_at' => $expiresAt]);

            return $lockedBatch;
        });

        if ($activatedBatch instanceof Batch) {
            activity(ActivityLogName::TopUpCardBatchImport->value)
                ->causedBy($request->user())
                ->performedOn($activatedBatch)
                ->event(ActivityLogEvent::StatusChanged->value)
                ->log('top_up_cards_batch_activated');
        }

        return back()->with('success', 'top_up_cards.batch_activated');
    }

    public function reverseBatchActivation(Request $request, Batch $batch): RedirectResponse
    {
        $reversedBatch = DB::transaction(function () use ($batch): Batch|string {
            $lockedBatch = Batch::query()->lockForUpdate()->findOrFail($batch->id);

            if ($lockedBatch->status !== BatchStatus::Active) {
                return 'top_up_cards.batch_not_active';
            }

            $cards = $lockedBatch
                ->topUpCards()
                ->lockForUpdate()
                ->get(['id', 'status', 'redeemed_at', 'redeemed_by', 'ledger_transaction_id']);
            if (
                $cards->contains(
                    fn(TopUpCard $card): bool => $card->status === TopUpCardStatus::Used ||
                        $card->redeemed_at !== null ||
                        $card->redeemed_by !== null ||
                        $card->ledger_transaction_id !== null,
                )
            ) {
                return 'top_up_cards.batch_has_used_cards';
            }

            if ($cards->isEmpty()) {
                return 'top_up_cards.batch_has_no_cards';
            }

            if (!$cards->every(fn(TopUpCard $card): bool => $card->status === TopUpCardStatus::Active)) {
                return 'top_up_cards.batch_cards_not_active';
            }

            $lockedBatch->topUpCards()->update([
                'status' => TopUpCardStatus::Pending->value,
                'activated_at' => null,
                'expires_at' => null,
                'updated_at' => now(),
            ]);
            $lockedBatch->update(['status' => BatchStatus::Pending, 'expires_at' => null]);

            return $lockedBatch;
        });

        if (is_string($reversedBatch)) {
            return back()->with('import_error', [
                'title' => 'top_up_cards.reverse_batch_failed',
                'key' => $reversedBatch,
                'replace' => [],
            ]);
        }

        activity(ActivityLogName::TopUpCardBatchImport->value)
            ->causedBy($request->user())
            ->performedOn($reversedBatch)
            ->event(ActivityLogEvent::StatusChanged->value)
            ->log('top_up_cards_batch_activation_reversed');

        return back()->with('success', 'top_up_cards.batch_activation_reversed');
    }

    public function destroyBatch(Request $request, Batch $batch): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($request, $batch): bool {
            $lockedBatch = Batch::query()->lockForUpdate()->findOrFail($batch->id);
            $cards = $lockedBatch
                ->topUpCards()
                ->lockForUpdate()
                ->get(['id', 'status', 'redeemed_at', 'redeemed_by', 'ledger_transaction_id']);
            if (
                $cards->contains(
                    fn(TopUpCard $card): bool => $card->status === TopUpCardStatus::Used ||
                        $card->redeemed_at !== null ||
                        $card->redeemed_by !== null ||
                        $card->ledger_transaction_id !== null,
                )
            ) {
                return false;
            }

            activity(ActivityLogName::TopUpCardBatchImport->value)
                ->causedBy($request->user())
                ->performedOn($lockedBatch)
                ->event(ActivityLogEvent::Deleted->value)
                ->log('top_up_cards_batch_deleted');

            DB::table('top_up_card')->where('batch_id', $lockedBatch->id)->delete();
            $lockedBatch->delete();

            return true;
        });

        if (!$deleted) {
            return back()->with('import_error', [
                'title' => 'top_up_cards.delete_batch_failed',
                'key' => 'top_up_cards.batch_has_used_cards_cannot_delete',
                'replace' => [],
            ]);
        }

        return back()->with('success', 'top_up_cards.batch_deleted');
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:csv', 'extensions:csv', 'max:30000'],
        ]);

        $lock = Cache::lock($this->generationGlobalLockKey(), 20);

        if (!$lock->get()) {
            return back()->with('error', 'top_up_cards.generation_in_progress');
        }

        $path = null;
        $token = null;

        try {
            $activeToken = Cache::get($this->generationGlobalActiveKey());
            $activeGeneration = is_string($activeToken) ? Cache::get('top_up_card_generation:' . $activeToken) : null;
            $activeBatch = is_string($activeToken)
                ? Cache::get('top_up_card_generation:' . $activeToken . ':batch')
                : null;

            if (
                is_array($activeGeneration) &&
                ($activeGeneration['status'] ?? null) === 'processing' &&
                !in_array($activeBatch['status'] ?? null, ['completed', 'failed'], true)
            ) {
                return back()->with('error', 'top_up_cards.generation_in_progress');
            }

            $path = $request->file('file')->store('imports/top-up-cards', 'local');

            if (!is_string($path)) {
                return back()->with('import_error', [
                    'key' => 'csv.import_errors.read_failed',
                    'replace' => [],
                ]);
            }

            $token = Str::random(64);
            $userId = (int) $request->user()->getKey();

            Cache::put(
                'top_up_card_generation:' . $token,
                [
                    'status' => 'processing',
                    'total_cards' => 0,
                    'completed_cards' => 0,
                    'total_chunks' => 0,
                    'completed_chunks' => 0,
                    'amounts' => [],
                    'office_codes' => [],
                    'user_id' => $userId,
                    'source' => 'csv_import',
                ],
                now()->addDay(),
            );
            Cache::put('top_up_card_generation:' . $token . ':batch', ['status' => 'processing'], now()->addDay());
            Cache::put($this->generationGlobalActiveKey(), $token, now()->addDay());
            $request->session()->put('top_up_card_generation_token', $token);
            $request->session()->put('top_up_card_office_batch', '');

            ImportGeneratedTopUpCardsJob::dispatch($path, $token, $userId)
                ->onConnection('redis')
                ->onQueue('top-up-cards');

            return redirect()->route('top-up-cards.card-import');
        } catch (\Throwable $exception) {
            if (is_string($path)) {
                Storage::disk('local')->delete($path);
            }

            if (is_string($token)) {
                Cache::forget('top_up_card_generation:' . $token);
                Cache::forget('top_up_card_generation:' . $token . ':batch');
                if (Cache::get($this->generationGlobalActiveKey()) === $token) {
                    Cache::forget($this->generationGlobalActiveKey());
                }
                $request->session()->forget('top_up_card_generation_token');
            }

            throw $exception;
        } finally {
            $lock->release();
        }
    }

    public function validateImport(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:csv', 'extensions:csv', 'max:30000'],
        ]);

        $path = $request->file('file')->store('imports/top-up-cards/validation', 'local');

        if (!is_string($path)) {
            return response()->json(['error' => ['key' => 'csv.import_errors.read_failed', 'replace' => []]], 422);
        }

        try {
            return response()->json(ImportGeneratedTopUpCardsJob::previewCsv($path));
        } catch (CsvImportException $exception) {
            return response()->json(
                ['error' => ['key' => $exception->translationKey, 'replace' => $exception->replace]],
                422,
            );
        } finally {
            Storage::disk('local')->delete($path);
        }
    }

    /**
     * @return array{status: string|null, message: string|null, message_replace: array<string, string|int>, total_cards: int, completed_cards: int, completed_chunks: int, total_chunks: int}|null
     */
    private function importProgress(Request $request): ?array
    {
        $token = $this->generationToken($request);

        if ($token === null) {
            return null;
        }

        $generation = Cache::get('top_up_card_generation:' . $token);

        if (!is_array($generation) || ($generation['source'] ?? null) !== 'csv_import') {
            return null;
        }

        $batch = Cache::get('top_up_card_generation:' . $token . ':batch');

        return [
            'status' => is_string($batch['status'] ?? null) ? $batch['status'] : $generation['status'] ?? null,
            'message' => is_string($generation['message'] ?? null) ? $generation['message'] : null,
            'message_replace' => is_array($generation['message_replace'] ?? null) ? $generation['message_replace'] : [],
            'total_cards' => (int) ($generation['total_cards'] ?? 0),
            'completed_cards' => (int) ($generation['completed_cards'] ?? 0),
            'completed_chunks' => (int) ($generation['completed_chunks'] ?? 0),
            'total_chunks' => (int) ($generation['total_chunks'] ?? 0),
        ];
    }

    private function generationToken(Request $request): ?string
    {
        $token = $request->session()->get('top_up_card_generation_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    private function generationGlobalLockKey(): string
    {
        return 'top_up_card_generation:lock';
    }

    private function generationGlobalActiveKey(): string
    {
        return 'top_up_card_generation:active';
    }
}
