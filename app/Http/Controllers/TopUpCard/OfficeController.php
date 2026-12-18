<?php

namespace App\Http\Controllers\TopUpCard;

use App\Enums\ActivityLogEvent;
use App\Enums\ActivityLogName;
use App\Http\Controllers\Controller;
use App\Http\Requests\TopUpCard\StoreOfficeRequest;
use App\Http\Requests\TopUpCard\UpdateOfficeRequest;
use App\Models\Office;
use App\Models\TopUpCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OfficeController extends Controller
{
    public function index(): Response
    {
        $officeQuery = Office::query()->withCount('topUpCards')->withSum('topUpCards', 'amount')->orderBy('created_at');
        $offices = $officeQuery->get();
        $denominationStats = TopUpCard::query()
            ->whereIn('office_id', $offices->modelKeys())
            ->select([
                'office_id',
                'amount',
                DB::raw('COUNT(*) as assigned_count'),
                DB::raw('SUM(amount) as assigned_value'),
                DB::raw(
                    "SUM(CASE WHEN status = 'used' OR redeemed_at IS NOT NULL OR redeemed_by IS NOT NULL OR ledger_transaction_id IS NOT NULL THEN 1 ELSE 0 END) as used_count",
                ),
                DB::raw(
                    "SUM(CASE WHEN status = 'used' OR redeemed_at IS NOT NULL OR redeemed_by IS NOT NULL OR ledger_transaction_id IS NOT NULL THEN amount ELSE 0 END) as used_value",
                ),
                DB::raw(
                    "SUM(CASE WHEN status = 'blocked' AND redeemed_at IS NULL AND redeemed_by IS NULL AND ledger_transaction_id IS NULL THEN 1 ELSE 0 END) as blocked_count",
                ),
                DB::raw(
                    "SUM(CASE WHEN status = 'blocked' AND redeemed_at IS NULL AND redeemed_by IS NULL AND ledger_transaction_id IS NULL THEN amount ELSE 0 END) as blocked_value",
                ),
                DB::raw(
                    "SUM(CASE WHEN status = 'expired' AND redeemed_at IS NULL AND redeemed_by IS NULL AND ledger_transaction_id IS NULL THEN 1 ELSE 0 END) as expired_count",
                ),
                DB::raw(
                    "SUM(CASE WHEN status = 'expired' AND redeemed_at IS NULL AND redeemed_by IS NULL AND ledger_transaction_id IS NULL THEN amount ELSE 0 END) as expired_value",
                ),
            ])
            ->with('office:id,name_en,name_mm,name_zh,cd')
            ->groupBy('office_id', 'amount')
            ->orderBy('office_id')
            ->orderBy('amount')
            ->get()
            ->map(
                fn(TopUpCard $card): array => [
                    'office_id' => (int) $card->office_id,
                    'office' => $card->office?->localizedName() ?? '',
                    'office_code' => (string) ($card->office?->cd ?? ''),
                    'denomination' => (float) $card->amount,
                    'assigned_count' => (int) $card->assigned_count,
                    'assigned_value' => (float) $card->assigned_value,
                    'used_count' => (int) $card->used_count,
                    'used_value' => (float) $card->used_value,
                    'blocked_count' => (int) $card->blocked_count,
                    'blocked_value' => (float) $card->blocked_value,
                    'expired_count' => (int) $card->expired_count,
                    'expired_value' => (float) $card->expired_value,
                    'remaining_count' =>
                        (int) $card->assigned_count -
                        (int) $card->used_count -
                        (int) $card->blocked_count -
                        (int) $card->expired_count,
                    'remaining_value' =>
                        (float) $card->assigned_value -
                        (float) $card->used_value -
                        (float) $card->blocked_value -
                        (float) $card->expired_value,
                ],
            )
            ->all();

        return Inertia::render('TopUpCards/Office', [
            'offices' => $offices,
            'denominationStats' => $denominationStats,
        ]);
    }

    public function store(StoreOfficeRequest $request): RedirectResponse
    {
        $office = Office::query()->create($request->validated());
        activity(ActivityLogName::TopUpCardOffice->value)
            ->causedBy($request->user())
            ->performedOn($office)
            ->event(ActivityLogEvent::Created->value)
            ->log('office_created');

        return back()->with('success', 'top_up_cards.office.created');
    }

    public function update(UpdateOfficeRequest $request, Office $office): RedirectResponse
    {
        $office->update($request->validated());

        activity(ActivityLogName::TopUpCardOffice->value)
            ->causedBy($request->user())
            ->performedOn($office)
            ->event(ActivityLogEvent::Updated->value)
            ->log('office_updated');

        return back()->with('success', 'top_up_cards.office.updated');
    }

    public function destroy(Request $request, Office $office): RedirectResponse
    {
        if ($office->topUpCards()->exists()) {
            return back()->with('error', __('top_up_cards.office.office_cannot_delete'));
        }

        activity(ActivityLogName::TopUpCardOffice->value)
            ->causedBy($request->user())
            ->performedOn($office)
            ->event(ActivityLogEvent::Deleted->value)
            ->log('office_deleted');

        $office->delete();

        return back()->with('success', __('top_up_cards.office.deleted'));
    }
}
