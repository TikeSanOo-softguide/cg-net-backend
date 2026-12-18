<?php

namespace Tests\Feature;

use App\Enums\TopUpCardStatus;
use App\Models\Admin;
use App\Models\Office;
use App\Models\TopUpCard;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TopUpReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_breaks_down_sales_and_remaining_value_by_office(): void
    {
        $this->travelTo(Carbon::parse('2026-10-15 12:00:00'));
        $admin = Admin::factory()->create();
        $officeOne = Office::factory()->create(['cd' => '01']);
        $officeTwo = Office::factory()->create(['cd' => '02']);

        TopUpCard::factory()->count(2)->create([
            'office_id' => $officeOne->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Used,
            'created_at' => '2026-06-01 12:00:00',
        ]);
        TopUpCard::factory()->create([
            'office_id' => $officeOne->id,
            'amount' => 500,
            'status' => TopUpCardStatus::Used,
            'created_at' => '2026-06-01 12:00:00',
        ]);
        TopUpCard::factory()->count(3)->create([
            'office_id' => $officeTwo->id,
            'amount' => 250,
            'status' => TopUpCardStatus::Used,
            'created_at' => '2026-06-01 12:00:00',
        ]);

        TopUpCard::factory()->create([
            'office_id' => $officeOne->id,
            'amount' => 250,
            'status' => TopUpCardStatus::Active,
            'expires_at' => '2027-01-01',
        ]);
        TopUpCard::factory()->create([
            'office_id' => $officeOne->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Active,
            'expires_at' => '2027-01-01',
        ]);
        TopUpCard::factory()->create([
            'office_id' => $officeTwo->id,
            'amount' => 500,
            'status' => TopUpCardStatus::Active,
            'expires_at' => '2027-01-01',
        ]);
        $this->actingAs($admin, 'web')
            ->get('/reports/top-ups?year=2026')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Reports/Top-UpReports/Index')
                    ->where('summary.total_card_value', 2300)
                    ->where('summary.total_sales_value', 1450)
                    ->where('summary.current_inventory_status.remaining_value', 850)
                    ->where('summary.best_selling_amount', 250)
                    ->where('summary.best_selling_cards', 3)
                    ->where('canViewCardHistory', true)
                    ->has('officeDistribution', 2)
                    ->where('officeDistribution.0.id', $officeTwo->id)
                    ->where('officeDistribution.0.code', '02')
                    ->where('officeDistribution.0.best_selling_amount', 250)
                    ->where('officeDistribution.0.best_selling_cards', 3)
                    ->where('officeDistribution.0.sold_cards', 3)
                    ->where('officeDistribution.0.sales_value', 750)
                    ->where('officeDistribution.0.remaining_cards', 1)
                    ->where('officeDistribution.0.remaining_value', 500)
                    ->where('officeDistribution.1.code', '01')
                    ->where('officeDistribution.1.best_selling_amount', 100)
                    ->where('officeDistribution.1.best_selling_cards', 2)
                    ->where('officeDistribution.1.sales_value', 700)
                    ->where('officeDistribution.1.remaining_value', 350)
                    ->where('trend.0.period_start', '2026-01-01')
                    ->where('trend.0.period_end', '2026-01-31'),
            );

        $this->actingAs($admin, 'web')
            ->get('/reports/top-ups?year=2026&amount=250.00')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('filters.amount', '250.00')
                    ->where('summary.best_selling_amount', null)
                    ->where('summary.best_selling_cards', 0)
                    ->where('summary.total_sales_value', 750)
                    ->where('officeDistribution.0.best_selling_amount', null)
                    ->where('officeDistribution.0.best_selling_cards', 0),
            );
    }

    public function test_report_filters_inventory_status_totals_by_date_range_office_and_amount(): void
    {
        $this->travelTo(Carbon::parse('2026-10-15 12:00:00'));
        $admin = Admin::factory()->create();
        $officeOne = Office::factory()->create(['cd' => '01']);
        $officeTwo = Office::factory()->create(['cd' => '02']);

        $createStatusCards = function (Office $office, int $amount, string $createdAt): void {
            foreach ([TopUpCardStatus::Used, TopUpCardStatus::Blocked, TopUpCardStatus::Expired, TopUpCardStatus::Active] as $status) {
                TopUpCard::factory()->create([
                    'office_id' => $office->id,
                    'amount' => $amount,
                    'status' => $status,
                    'created_at' => $createdAt,
                    'expires_at' => $status === TopUpCardStatus::Active ? '2027-01-01' : null,
                ]);
            }
        };

        $createStatusCards($officeOne, 250, '2026-06-15 12:00:00');
        $createStatusCards($officeOne, 250, '2026-07-15 12:00:00');
        $createStatusCards($officeOne, 100, '2026-06-15 12:00:00');
        $createStatusCards($officeTwo, 250, '2026-06-15 12:00:00');

        $this->actingAs($admin, 'web')
            ->get(
                "/reports/top-ups?mode=date_range&from=2026-06-01&to=2026-06-30&office={$officeOne->id}&amount=250.00",
            )
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('summary.total_cards', 4)
                    ->where('summary.total_card_value', 1000)
                    ->where('summary.total_sales_value', 250)
                    ->where('summary.current_inventory_status.used_cards', 1)
                    ->where('summary.current_inventory_status.used_value', 250)
                    ->where('summary.current_inventory_status.blocked_cards', 1)
                    ->where('summary.current_inventory_status.blocked_value', 250)
                    ->where('summary.current_inventory_status.expired_cards', 1)
                    ->where('summary.current_inventory_status.expired_value', 250)
                    ->where('summary.current_inventory_status.remaining_cards', 1)
                    ->where('summary.current_inventory_status.remaining_value', 250)
                    ->where('trend.0.period_start', '2026-06-01')
                    ->where('trend.0.period_end', '2026-06-07')
                    ->where('trend.4.period_start', '2026-06-29')
                    ->where('trend.4.period_end', '2026-06-30')
                    ->where('officeDistribution.0.remaining_cards', 1)
                    ->where('officeDistribution.0.remaining_value', 250),
            );
    }
}
