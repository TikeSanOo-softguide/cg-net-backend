<?php

namespace Tests\Feature;

use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Enums\TopUpCardStatus;
use App\Enums\UserStatus;
use App\Enums\WalletStatus;
use App\Models\Batch;
use App\Models\LedgerTransaction;
use App\Models\TopUpCard;
use App\Models\User;
use App\Models\Wallet;
use App\Services\TopUpCard\TopUpCardRedemptionService;
use Database\Seeders\TopUpCardRedemptionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TopUpCardRedemptionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_posts_top_up_transactions_for_all_batches_once(): void
    {
        $users = User::factory()->count(11)->create();

        foreach ($users as $user) {
            Wallet::factory()->create([
                'user_id' => $user->id,
                'balance' => 0,
                'status' => WalletStatus::Active,
                'version' => 1,
            ]);
        }
        $users->take(10)->each(fn (User $user) => $user->update(['status' => UserStatus::Suspended]));

        $batchOne = Batch::factory()->create();
        $batchTwo = Batch::factory()->create();
        $cardInBatchOne = TopUpCard::factory()->create([
            'amount' => 50,
            'batch_id' => $batchOne->id,
            'status' => TopUpCardStatus::Active,
        ]);
        $cardInBatchTwo = TopUpCard::factory()->create([
            'batch_id' => $batchTwo->id,
            'amount' => 100,
            'status' => TopUpCardStatus::Active,
        ]);

        $seeder = app(TopUpCardRedemptionSeeder::class);
        $seeder->run(app(TopUpCardRedemptionService::class));

        foreach ([$cardInBatchOne, $cardInBatchTwo] as $card) {
            $card->refresh();
            $this->assertSame(TopUpCardStatus::Used, $card->status);
            $this->assertNotNull($card->redeemed_at);
            $this->assertSame($users->last()->id, $card->redeemed_by);

            $transaction = LedgerTransaction::query()->findOrFail($card->ledger_transaction_id);
            $this->assertSame(LedgerTransactionType::Topup, $transaction->type);
            $this->assertSame(LedgerTransactionStatus::Completed, $transaction->status);
            $this->assertSame(2, $transaction->entries()->count());
            $this->assertSame($users->last()->id, $transaction->wallet->user_id);
        }

        $transaction = LedgerTransaction::query()->findOrFail($cardInBatchOne->ledger_transaction_id);
        $wallet = Wallet::query()->findOrFail($transaction->wallet_id);
        $creditedAmount = LedgerTransaction::query()->where('wallet_id', $wallet->id)->sum('amount');
        $this->assertEquals($creditedAmount, $wallet->balance);

        $transactionCount = LedgerTransaction::query()->count();
        $seeder->run(app(TopUpCardRedemptionService::class));

        $this->assertSame($transactionCount, LedgerTransaction::query()->count());
    }
}
