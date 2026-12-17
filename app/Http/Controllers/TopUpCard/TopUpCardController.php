<?php

namespace App\Http\Controllers\TopUpCard;

use App\Enums\ActivityLogEvent;
use App\Enums\ActivityLogName;
use App\Enums\TopUpCardStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ExportTopUpCardHistoryJob;
use App\Models\Admin;
use App\Models\Batch;
use App\Models\Office;
use App\Models\TopUpCard;
use App\Support\AppPermissions;
use App\Support\TopUpCardHistoryQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TopUpCardController extends Controller
{
    public function block(Request $request, TopUpCard $topUpCard): RedirectResponse
    {
        if ($topUpCard->status !== TopUpCardStatus::Active) {
            return back()->with('error', 'top_up_cards.cannot_block');
        }

        $topUpCard->update(['status' => TopUpCardStatus::Blocked]);

        activity(ActivityLogName::TopUpCards->value)
            ->causedBy($request->user())
            ->performedOn($topUpCard)
            ->event(ActivityLogEvent::Blocked->value)
            ->log('top_up_card_blocked');

        return back()->with('success', 'top_up_cards.blocked');
    }

    public function cardHistory(Request $request): Response
    {
        $filters = $this->historyFilters($request);
        $canViewPins = $this->canViewPins($request);

        $batches = Batch::query()
            ->select(['id', 'batch_no'])
            ->orderByDesc('id')
            ->get();

        if ($filters['batch'] === '' && !$request->query->has('batch')) {
            $filters['batch'] =
                $this->latestCompletedImportBatchId();
        }

        $cards = app(TopUpCardHistoryQuery::class)
            ->build($filters)
            ->paginate(15)
            ->withQueryString()
            ->appends(['batch' => $filters['batch'] === '' ? 'all' : $filters['batch']])
            ->through(fn(TopUpCard $card) => $this->payload($card, $canViewPins));

        return Inertia::render('TopUpCards/CardHistory', [
            'cards' => $cards,
            'canViewPins' => $canViewPins,
            'amounts' => $this->amountOptions(),
            'offices' => $this->officeOptions(),
            'batches' => $batches,
            'stats' => $this->stats($filters['status'], $filters['amount'], $filters['batch'], $filters['office']),
            'filters' => $filters,
        ]);
    }

    public function queueCardHistoryExport(Request $request): JsonResponse
    {
        $filters = $this->historyFilters($request);

        if ($filters['batch'] === '' && !$request->has('batch')) {
            $filters['batch'] =
                $this->latestCompletedImportBatchId();
        }

        $exportId = (string) Str::uuid();
        $filename = 'top_up_card_history_' . now()->format('Ymd_His') . '.csv';
        Cache::put(
            ExportTopUpCardHistoryJob::cacheKey($exportId),
            [
                'user_id' => (int) $request->user()->getAuthIdentifier(),
                'status' => 'queued',
                'processed' => 0,
                'total' => null,
                'filename' => $filename,
            ],
            now()->addDay(),
        );

        ExportTopUpCardHistoryJob::dispatch(
            $exportId,
            (int) $request->user()->getAuthIdentifier(),
            $filters,
            $this->canViewPins($request),
            $filename,
        );

        return response()->json(
            [
                'id' => $exportId,
                'status' => 'queued',
                'processed' => 0,
                'total' => null,
            ],
            202,
        );
    }

    public function cardHistoryExportStatus(Request $request, string $exportId): JsonResponse
    {
        $state = $this->ownedCardHistoryExport($request, $exportId);

        return response()->json([
            'id' => $exportId,
            'status' => $state['status'] ?? 'queued',
            'processed' => (int) ($state['processed'] ?? 0),
            'total' => isset($state['total']) ? (int) $state['total'] : null,
            'message' => $state['message'] ?? null,
        ]);
    }

    public function downloadCardHistoryExport(Request $request, string $exportId): BinaryFileResponse
    {
        $state = $this->ownedCardHistoryExport($request, $exportId);
        $path = $state['path'] ?? null;

        abort_unless(
            ($state['status'] ?? null) === 'completed' && is_string($path) && Storage::disk('local')->exists($path),
            404,
        );

        return response()
            ->download(
                Storage::disk('local')->path($path),
                (string) ($state['filename'] ?? 'top_up_card_history.csv'),
                ['Content-Type' => 'text/csv; charset=UTF-8'],
            )
            ->deleteFileAfterSend(true);
    }

    private function ownedCardHistoryExport(Request $request, string $exportId): array
    {
        abort_unless(Str::isUuid($exportId), 404);

        $state = Cache::get(ExportTopUpCardHistoryJob::cacheKey($exportId));

        abort_unless(
            is_array($state) && (int) ($state['user_id'] ?? 0) === (int) $request->user()->getAuthIdentifier(),
            404,
        );

        return $state;
    }

    private function canViewPins(Request $request): bool
    {
        $admin = $request->user();

        return $admin instanceof Admin && $admin->hasRole(AppPermissions::SuperAdmin);
    }

    private function latestCompletedImportBatchId(): string
    {
        return (string) (Batch::query()
            ->where('metadata->import_status', 'completed')
            ->orderByDesc('id')
            ->value('id') ?? '');
    }

    /**
     * @return array{search: string, status: string, amount: string, office: string, batch: string, from: string, to: string, sort: string, direction: string}
     */
    private function historyFilters(Request $request): array
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $status = $request->string('status')->toString();
        $sort = $request->string('sort')->toString();
        $batch = $request->string('batch')->toString();

        return [
            'search' => trim($request->string('search')->toString()),
            'status' => in_array($status, array_column(TopUpCardStatus::cases(), 'value'), true) ? $status : '',
            'amount' => $request->string('amount')->toString(),
            'office' => $request->string('office')->toString(),
            'batch' => $batch === 'all' ? '' : $batch,
            'from' => $request->string('from')->toString(),
            'to' => $request->string('to')->toString(),
            'sort' => in_array($sort, ['serial_no', 'amount', 'status', 'created_at'], true) ? $sort : 'created_at',
            'direction' => $request->string('direction')->toString() === 'asc' ? 'asc' : 'desc',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(TopUpCard $card, bool $canViewPins): array
    {
        $status = $card->status;

        if ($status === TopUpCardStatus::Active && $card->expires_at?->copy()->endOfDay()->isPast()) {
            $status = TopUpCardStatus::Expired;
        }

        return [
            'id' => $card->id,
            'serial_no' => $card->serial_no,
            'pin' => $canViewPins && $card->pin_encrypted !== null ? Crypt::decryptString($card->pin_encrypted) : null,
            'amount' => $card->amount,
            'status' => $status->value,
            'activated_at' => $card->activated_at?->toDateString(),
            'expires_at' => $card->expires_at?->toDateString(),
            'redeemed_at' => $card->redeemed_at?->toIso8601String(),
            'redeemed_by_id' => $card->redeemed_by,
            'redeemed_by' => $card->redeemedBy?->name,
            'redeemed_by_phone' => $card->redeemedBy?->phone,
            'batch_no' => $card->batch?->batch_no,
            'batch_status' => $card->batch?->status,
            'office' => $card->office
                ? [
                    'name' => $card->office->localizedName(),
                    'code' => (string) $card->office->cd,
                ]
                : null,
            'transaction_id' => $card->ledgerTransaction?->id,
            'transaction_no' => $card->ledgerTransaction?->transaction_no,
        ];
    }

    /**
     * @return list<array{id: int, name: string, code: string}>
     */
    private function officeOptions(): array
    {
        return Office::query()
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
    }

    /**
     * @return list<int>
     */
    private function amountOptions(): array
    {
        return [50, 100, 150, 500];
    }

    private function stats(string $status, string $amount, string $batch, string $office): array
    {
        $cards = TopUpCard::query()
            ->when($status !== '', function ($query) use ($status): void {
                $query->where('status', $status);
            })
            ->when($amount !== '' && is_numeric($amount), function ($query) use ($amount): void {
                $query->where('amount', $amount);
            })
            ->when(ctype_digit($office), function ($query) use ($office): void {
                $query->where('office_id', (int) $office);
            })
            ->when($batch !== '', function ($query) use ($batch): void {
                if (ctype_digit($batch)) {
                    $query->where('batch_id', (int) $batch);
                } else {
                    $query->whereHas('batch', function ($query) use ($batch): void {
                        $query->where('batch_no', $batch);
                    });
                }
            });

        return [
            'total' => (clone $cards)->count(),
            'total_value' => (int) (clone $cards)->sum('amount'),
            'pending' => (clone $cards)->where('status', TopUpCardStatus::Pending)->count(),
            'active' => (clone $cards)->where('status', TopUpCardStatus::Active)->count(),
            'used' => (clone $cards)->where('status', TopUpCardStatus::Used)->count(),
            'expired' => (clone $cards)->where('status', TopUpCardStatus::Expired)->count(),
            'blocked' => (clone $cards)->where('status', TopUpCardStatus::Blocked)->count(),
            'pending_value' => (int) (clone $cards)->where('status', TopUpCardStatus::Pending)->sum('amount'),
            'active_value' => (int) (clone $cards)->where('status', TopUpCardStatus::Active)->sum('amount'),
            'used_value' => (int) (clone $cards)->where('status', TopUpCardStatus::Used)->sum('amount'),
            'expired_value' => (int) (clone $cards)->where('status', TopUpCardStatus::Expired)->sum('amount'),
            'blocked_value' => (int) (clone $cards)->where('status', TopUpCardStatus::Blocked)->sum('amount'),
        ];
    }
}
