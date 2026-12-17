<?php

namespace App\Http\Controllers\Reports;

use App\Enums\FinancialSummaryScanType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\RunFinancialSummaryCheckRequest;
use App\Jobs\GenerateFinancialSummarySnapshot;
use App\Models\FinancialSummarySnapshot;
use App\Services\AdminNotification\AdminNotificationReadStatus;
use App\Support\LedgerHealthWindow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class FinancialSummaryController extends Controller
{
    public function index(Request $request, AdminNotificationReadStatus $readStatus): Response
    {
        $type = $request->string('type')->toString();
        if ($type === '' && $request->integer('snapshot') > 0) {
            $type = FinancialSummarySnapshot::query()
                ->whereKey($request->integer('snapshot'))
                ->first(['type'])
                ?->type->value ?? '';
        }

        $scanType = $this->resolveScanType($type);
        [$defaultWindowStart, $defaultWindowEnd] = LedgerHealthWindow::forCloseDate();
        $snapshots = FinancialSummarySnapshot::query()
            ->where('status', 'completed')
            ->where('type', $scanType)
            ->latest('id')
            ->limit(50)
            ->get(['id', 'type', 'checked_at', 'window_start', 'window_end']);
        $unreadSnapshotIds = $readStatus->unreadReferenceIds(
            (int) $request->user()->getAuthIdentifier(),
            'financial_summary_snapshot',
            $snapshots->pluck('id')->all(),
        );

        $selectedSnapshotId = $request->integer('snapshot');
        $selectedSnapshot = $snapshots->firstWhere('id', $selectedSnapshotId) ?? $snapshots->first();
        $snapshot = $selectedSnapshot
            ? FinancialSummarySnapshot::query()->where('status', 'completed')->find($selectedSnapshot->id)
            : null;
        $latestRun = FinancialSummarySnapshot::query()->latest('id')->first();
        $activeRun = FinancialSummarySnapshot::query()
            ->whereIn('status', ['queued', 'running'])
            ->latest('id')
            ->first();
        $run = $activeRun ?? $latestRun;

        return Inertia::render('Reports/FinancialSummary/Index', [
            'scanType' => $scanType->value,
            'defaultWindow' => [
                'start' => $defaultWindowStart->timezone(config('app.timezone'))->format('Y-m-d\TH:i:s'),
                'end' => $defaultWindowEnd->timezone(config('app.timezone'))->format('Y-m-d\TH:i:s'),
            ],
            'snapshot' => $snapshot
                ? [
                    ...$snapshot->results ?? [],
                    'checked_at' => $snapshot->checked_at?->toISOString(),
                    'type' => $snapshot->type->value,
                    'window_start' => $snapshot->window_start?->toISOString(),
                    'window_end' => $snapshot->window_end?->toISOString(),
                ]
                : null,
            'snapshotId' => $snapshot?->id,
            'snapshots' => $snapshots
                ->map(
                    fn (FinancialSummarySnapshot $item): array => [
                        'id' => $item->id,
                        'type' => $item->type->value,
                        'checked_at' => $item->checked_at?->toISOString(),
                        'window_start' => $item->window_start?->toISOString(),
                        'window_end' => $item->window_end?->toISOString(),
                        'notification_unread' => in_array($item->id, $unreadSnapshotIds, true),
                    ],
                )
                ->values(),
            'run' => $run
                ? [
                    'id' => $run->id,
                    'type' => $run->type->value,
                    'status' => $run->status,
                    'requested_at' => $run->created_at?->toISOString(),
                ]
                : null,
        ]);
    }

    public function check(RunFinancialSummaryCheckRequest $request): RedirectResponse
    {
        $scanType = FinancialSummaryScanType::from($request->string('type')->toString());
        $activeRun = FinancialSummarySnapshot::query()
            ->whereIn('status', ['queued', 'running'])
            ->latest('id')
            ->first();

        if ($activeRun) {
            return redirect()
                ->route('reports.financial-summary.index', [
                    'type' => $activeRun->type->value,
                    'snapshot' => $activeRun->id,
                ])
                ->with('success', 'financial_summary_report.already_running');
        }

        $windowStart = null;
        $windowEnd = null;
        if ($scanType === FinancialSummaryScanType::Range) {
            $timezone = (string) config('app.timezone', 'UTC');
            $windowStart = Carbon::parse($request->string('from')->toString(), $timezone)->utc();
            $windowEnd = Carbon::parse($request->string('to')->toString(), $timezone)->utc();
        }

        $snapshot = FinancialSummarySnapshot::query()->create([
            'requested_by' => $request->user()->getAuthIdentifier(),
            'type' => $scanType,
            'window_start' => $windowStart,
            'window_end' => $windowEnd,
            'status' => 'queued',
        ]);

        try {
            GenerateFinancialSummarySnapshot::dispatch($snapshot->id);
        } catch (Throwable $exception) {
            $snapshot->update([
                'status' => 'failed',
                'error' => $exception->getMessage(),
            ]);
            Log::error('Failed to dispatch financial summary snapshot.', [
                'snapshot_id' => $snapshot->id,
                'exception' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        return redirect()
            ->route('reports.financial-summary.index', [
                'type' => $scanType->value,
                'snapshot' => $snapshot->id,
            ])
            ->with('success', 'financial_summary_report.check_queued');
    }

    private function resolveScanType(string $value): FinancialSummaryScanType
    {
        return FinancialSummaryScanType::tryFrom($value) ?? FinancialSummaryScanType::Full;
    }
}
