<?php

namespace App\Http\Controllers\TopUpReport;

use App\Enums\TopUpCardStatus;
use App\Http\Controllers\Controller;
use App\Models\Office;
use App\Models\TopUpCard;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TopUpReportController extends Controller
{
    public function index(Request $request): Response
    {
        $amounts = TopUpCard::query()->select('amount')->distinct()->orderBy('amount')->pluck('amount');
        $filters = $request->validate([
            'mode' => ['nullable', Rule::in(['yearly', 'date_range'])],
            'year' => ['nullable', 'integer', 'between:2000,'.now()->year],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'office' => ['nullable', 'integer', 'exists:offices,id'],
            'amount' => ['nullable', 'numeric', Rule::in($amounts->all())],
        ]);

        $mode = $filters['mode'] ?? (isset($filters['from']) || isset($filters['to']) ? 'date_range' : 'yearly');
        $year = (int) ($filters['year'] ?? now()->year);
        [$fromDate, $toDate] = $this->resolveDateRange($filters, $mode, $year);
        $start = Carbon::parse($fromDate)->startOfDay();
        $end = Carbon::parse($toDate)->endOfDay();

        $cards = TopUpCard::query()
            ->whereBetween('created_at', [$start, $end])
            ->when($filters['office'] ?? null, fn ($query, int $office) => $query->where('office_id', $office))
            ->when($filters['amount'] ?? null, fn ($query, int $amount) => $query->where('amount', $amount));

        $totalCards = (clone $cards)->count();
        $totalCardValue = (float) (clone $cards)->sum('amount');
        $soldCards = (clone $cards)->where('status', TopUpCardStatus::Used);
        $totalSalesValue = (float) (clone $soldCards)->sum('amount');
        $remainingCards = (clone $cards)
            ->where('status', TopUpCardStatus::Active)
            ->whereDate('expires_at', '>=', today());
        $inventoryStatus = (clone $cards)
            ->selectRaw(
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as used_cards,
                 SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as used_value,
                 SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as blocked_cards,
                 SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as blocked_value,
                 SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as expired_cards,
                 SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as expired_value,
                 SUM(CASE WHEN status = ? AND DATE(expires_at) >= ? THEN 1 ELSE 0 END) as remaining_cards,
                 SUM(CASE WHEN status = ? AND DATE(expires_at) >= ? THEN amount ELSE 0 END) as remaining_value',
                [
                    TopUpCardStatus::Used->value,
                    TopUpCardStatus::Used->value,
                    TopUpCardStatus::Blocked->value,
                    TopUpCardStatus::Blocked->value,
                    TopUpCardStatus::Expired->value,
                    TopUpCardStatus::Expired->value,
                    TopUpCardStatus::Active->value,
                    today()->toDateString(),
                    TopUpCardStatus::Active->value,
                    today()->toDateString(),
                ],
            )
            ->first();
        $remainingCardValue = (float) ($inventoryStatus->remaining_value ?? 0);

        $bestSellingCard = isset($filters['amount'])
            ? null
            : (clone $soldCards)
                ->selectRaw('amount, COUNT(*) as sold_cards')
                ->groupBy('amount')
                ->orderByDesc('sold_cards')
                ->orderBy('amount')
                ->first();

        $dailyActivity = (clone $cards)
            ->selectRaw(
                'DATE(created_at) as date, COUNT(*) as generated, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as redeemed',
                [TopUpCardStatus::Used->value],
            )
            ->groupByRaw('DATE(created_at)')
            ->orderBy('date')
            ->get();
        $trend = $this->activitySeries($dailyActivity, $start, $end);

        $officeSales = (clone $soldCards)
            ->selectRaw('office_id, COUNT(*) as sold_cards, SUM(amount) as sales_value')
            ->groupBy('office_id')
            ->get()
            ->keyBy('office_id');
        $officeBestSellers = isset($filters['amount'])
            ? collect()
            : (clone $soldCards)
                ->selectRaw('office_id, amount, COUNT(*) as sold_cards')
                ->groupBy('office_id', 'amount')
                ->orderBy('office_id')
                ->orderByDesc('sold_cards')
                ->orderBy('amount')
                ->get()
                ->unique('office_id')
                ->keyBy('office_id');
        $officeInventory = (clone $remainingCards)
            ->selectRaw('office_id, COUNT(*) as remaining_cards, SUM(amount) as remaining_value')
            ->groupBy('office_id')
            ->get()
            ->keyBy('office_id');
        $officeDistribution = Office::query()
            ->when($filters['office'] ?? null, fn ($query, int $office) => $query->where('id', $office))
            ->orderBy('cd')
            ->get(['id', 'name_en', 'name_mm', 'name_zh', 'cd'])
            ->map(function (Office $office) use (
                $officeSales,
                $officeBestSellers,
                $officeInventory,
            ): array {
                $sales = $officeSales->get($office->id);
                $bestSeller = $officeBestSellers->get($office->id);
                $inventory = $officeInventory->get($office->id);

                return [
                    'id' => (int) $office->id,
                    'name_en' => $office->name_en,
                    'name_mm' => $office->name_mm,
                    'name_zh' => $office->name_zh,
                    'code' => $office->cd,
                    'sold_cards' => (int) ($sales->sold_cards ?? 0),
                    'sales_value' => (float) ($sales->sales_value ?? 0),
                    'remaining_cards' => (int) ($inventory->remaining_cards ?? 0),
                    'remaining_value' => (float) ($inventory->remaining_value ?? 0),
                    'best_selling_amount' => $bestSeller ? (float) $bestSeller->amount : null,
                    'best_selling_cards' => (int) ($bestSeller->sold_cards ?? 0),
                ];
            })
            ->sortByDesc('sales_value')
            ->values();

        return Inertia::render('Reports/Top-UpReports/Index', [
            'filters' => [
                'mode' => $mode,
                'year' => (string) $year,
                'from' => $fromDate,
                'to' => $toDate,
                'office' => isset($filters['office']) ? (string) $filters['office'] : 'all',
                'amount' => isset($filters['amount']) ? (string) $filters['amount'] : 'all',
            ],
            'years' => collect(range(now()->year, 2024))->map(
                fn (int $value) => ['value' => (string) $value, 'label' => (string) $value],
            ),
            'summary' => [
                'total_cards' => $totalCards,
                'total_card_value' => $totalCardValue,
                'best_selling_amount' => $bestSellingCard ? (float) $bestSellingCard->amount : null,
                'best_selling_cards' => $bestSellingCard ? (int) $bestSellingCard->sold_cards : 0,
                'total_sales_value' => $totalSalesValue,
                'current_inventory_status' => [
                    'used_cards' => (int) ($inventoryStatus->used_cards ?? 0),
                    'used_value' => (float) ($inventoryStatus->used_value ?? 0),
                    'blocked_cards' => (int) ($inventoryStatus->blocked_cards ?? 0),
                    'blocked_value' => (float) ($inventoryStatus->blocked_value ?? 0),
                    'expired_cards' => (int) ($inventoryStatus->expired_cards ?? 0),
                    'expired_value' => (float) ($inventoryStatus->expired_value ?? 0),
                    'remaining_cards' => (int) ($inventoryStatus->remaining_cards ?? 0),
                    'remaining_value' => $remainingCardValue,
                ],
            ],
            'trend' => $trend,
            'hasCards' => $totalCards > 0,
            'canViewCardHistory' => $request->user()?->can('top-up-cards.menu') ?? false,
            'officeDistribution' => $officeDistribution,
            'offices' => Office::query()
                ->orderBy('cd')
                ->get(['id', 'name_en', 'name_mm', 'name_zh', 'cd'])
                ->map(
                    fn (Office $office) => [
                        'value' => (string) $office->id,
                        'name_en' => $office->name_en,
                        'name_mm' => $office->name_mm,
                        'name_zh' => $office->name_zh,
                        'code' => $office->cd,
                    ],
                )
                ->values(),
            'amounts' => $amounts->map(fn ($amount) => (string) $amount)->values(),
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveDateRange(array $filters, string $mode, int $year): array
    {
        if ($mode === 'yearly') {
            return [
                Carbon::create($year, 1, 1)->startOfDay()->toDateString(),
                Carbon::create($year, 12, 31)->endOfDay()->toDateString(),
            ];
        }

        $fromDate = isset($filters['from'])
            ? Carbon::parse($filters['from'])->toDateString()
            : now()->startOfMonth()->toDateString();
        $toDate = isset($filters['to']) ? Carbon::parse($filters['to'])->toDateString() : today()->toDateString();

        if ($fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        return [$fromDate, $toDate];
    }

    /**
     * @param  Collection<int, TopUpCard>  $dailyActivity
     * @return Collection<int, array{label: string, period_start: string, period_end: string, generated: int, redeemed: int}>
     */
    private function activitySeries(Collection $dailyActivity, Carbon $start, Carbon $end): Collection
    {
        $daily = $dailyActivity->mapWithKeys(
            fn ($row) => [
                Carbon::parse($row->date)->toDateString() => [
                    'generated' => (int) $row->generated,
                    'redeemed' => (int) $row->redeemed,
                ],
            ],
        );
        $rangeInDays = $start
            ->copy()
            ->startOfDay()
            ->diffInDays($end->copy()->startOfDay());

        if ($rangeInDays > 62) {
            $grouped = [];
            foreach ($daily as $date => $counts) {
                $key = Carbon::parse($date)->format('Y-m');
                foreach ($counts as $type => $count) {
                    $grouped[$key][$type] = ($grouped[$key][$type] ?? 0) + $count;
                }
            }

            $series = collect();
            $cursor = $start->copy()->startOfMonth();
            $last = $end->copy()->startOfMonth();
            while ($cursor->lte($last)) {
                $key = $cursor->format('Y-m');
                $periodStart = $cursor->copy()->max($start);
                $periodEnd = $cursor->copy()->endOfMonth()->min($end);
                $series->push([
                    'label' => $cursor->format('M Y'),
                    'period_start' => $periodStart->toDateString(),
                    'period_end' => $periodEnd->toDateString(),
                    'generated' => (int) ($grouped[$key]['generated'] ?? 0),
                    'redeemed' => (int) ($grouped[$key]['redeemed'] ?? 0),
                ]);
                $cursor->addMonth();
            }

            return $series->values();
        }

        if ($rangeInDays > 14) {
            $grouped = [];
            foreach ($daily as $date => $counts) {
                $key = Carbon::parse($date)->startOfWeek()->toDateString();
                foreach ($counts as $type => $count) {
                    $grouped[$key][$type] = ($grouped[$key][$type] ?? 0) + $count;
                }
            }

            $series = collect();
            $cursor = $start->copy()->startOfWeek();
            $last = $end->copy()->startOfWeek();
            while ($cursor->lte($last)) {
                $weekEnd = $cursor->copy()->endOfWeek();
                $labelStart = $cursor->lt($start) ? $start : $cursor;
                $labelEnd = $weekEnd->gt($end) ? $end : $weekEnd;
                $key = $cursor->toDateString();
                $series->push([
                    'label' => $labelStart->format('M j').'-'.$labelEnd->format('M j'),
                    'period_start' => $labelStart->toDateString(),
                    'period_end' => $labelEnd->toDateString(),
                    'generated' => (int) ($grouped[$key]['generated'] ?? 0),
                    'redeemed' => (int) ($grouped[$key]['redeemed'] ?? 0),
                ]);
                $cursor->addWeek();
            }

            return $series->values();
        }

        return collect(CarbonPeriod::create($start->copy()->startOfDay(), $end->copy()->startOfDay()))
            ->map(function (DateTimeInterface $day) use ($daily): array {
                $date = Carbon::parse($day)->toDateString();
                $counts = $daily[$date] ?? [];

                return [
                    'label' => Carbon::parse($day)->format('M j'),
                    'period_start' => $date,
                    'period_end' => $date,
                    'generated' => (int) ($counts['generated'] ?? 0),
                    'redeemed' => (int) ($counts['redeemed'] ?? 0),
                ];
            })
            ->values();
    }
}
