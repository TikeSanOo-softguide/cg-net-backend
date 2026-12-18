<?php

namespace Tests\Feature;

use App\Enums\BatchStatus;
use App\Enums\TopUpCardStatus;
use App\Models\Batch;
use App\Models\TopUpCard;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpireTopUpCardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_expiration_command_expires_overdue_batches_and_their_active_cards(): void
    {
        $this->travelTo(Carbon::parse('2026-12-16 12:00:00'));

        $overdueBatch = Batch::factory()->create([
            'batch_no' => 'EXPIRED-BATCH-1',
            'status' => BatchStatus::Active,
            'expires_at' => '2026-12-15',
        ]);
        $alreadyExpiredBatch = Batch::factory()->create([
            'batch_no' => 'EXPIRED-BATCH-2',
            'status' => BatchStatus::Expired,
            'expires_at' => '2026-12-15',
        ]);
        $futureBatch = Batch::factory()->create([
            'batch_no' => 'FUTURE-BATCH',
            'status' => BatchStatus::Active,
            'expires_at' => '2026-12-17',
        ]);

        $overdueCard = TopUpCard::factory()->create([
            'batch_id' => $overdueBatch->id,
            'status' => TopUpCardStatus::Active,
            'expires_at' => '2026-12-15',
        ]);
        $activeCardInExpiredBatch = TopUpCard::factory()->create([
            'batch_id' => $alreadyExpiredBatch->id,
            'status' => TopUpCardStatus::Active,
            'expires_at' => '2027-12-15',
        ]);
        $pendingCardInExpiredBatch = TopUpCard::factory()->create([
            'batch_id' => $alreadyExpiredBatch->id,
            'status' => TopUpCardStatus::Pending,
            'expires_at' => null,
        ]);
        $usedCard = TopUpCard::factory()->create([
            'batch_id' => $overdueBatch->id,
            'status' => TopUpCardStatus::Used,
            'redeemed_at' => now(),
            'expires_at' => '2026-12-15',
        ]);
        $blockedCard = TopUpCard::factory()->create([
            'batch_id' => $overdueBatch->id,
            'status' => TopUpCardStatus::Blocked,
            'expires_at' => '2026-12-15',
        ]);
        $futureCard = TopUpCard::factory()->create([
            'batch_id' => $futureBatch->id,
            'status' => TopUpCardStatus::Active,
            'expires_at' => '2026-12-17',
        ]);
        $pendingFutureCard = TopUpCard::factory()->create([
            'batch_id' => $futureBatch->id,
            'status' => TopUpCardStatus::Pending,
            'expires_at' => null,
        ]);

        $this->artisan('top-up-cards:expire')
            ->expectsOutput('Marked 3 top-up card(s) and 1 batch(es) as expired.')
            ->assertSuccessful();

        $this->assertDatabaseHas('batches', [
            'id' => $overdueBatch->id,
            'status' => BatchStatus::Expired->value,
        ]);
        $this->assertDatabaseHas('batches', [
            'id' => $futureBatch->id,
            'status' => BatchStatus::Active->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $overdueCard->id,
            'status' => TopUpCardStatus::Expired->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $activeCardInExpiredBatch->id,
            'status' => TopUpCardStatus::Expired->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $pendingCardInExpiredBatch->id,
            'status' => TopUpCardStatus::Expired->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $usedCard->id,
            'status' => TopUpCardStatus::Used->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $blockedCard->id,
            'status' => TopUpCardStatus::Blocked->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $futureCard->id,
            'status' => TopUpCardStatus::Active->value,
        ]);
        $this->assertDatabaseHas('top_up_card', [
            'id' => $pendingFutureCard->id,
            'status' => TopUpCardStatus::Pending->value,
        ]);
    }
}
