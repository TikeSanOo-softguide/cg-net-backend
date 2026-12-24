<?php

namespace Database\Seeders;

use App\Enums\TopUpCardStatus;
use App\Enums\UserStatus;
use App\Enums\WalletStatus;
use App\Models\TopUpCard;
use App\Models\User;
use App\Services\TopUpCard\TopUpCardRedemptionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

class TopUpCardRedemptionSeeder extends Seeder
{
    public function run(TopUpCardRedemptionService $redemption): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Top-up redemption seed data must not be run in production.');
        }

        $users = User::query()
            ->where('status', UserStatus::Active->value)
            ->with('wallet')
            ->get();
        $recipients = $users
            ->filter(fn (User $user): bool => $user->wallet?->status === WalletStatus::Active)
            ->values();

        if ($users->isEmpty() || $recipients->isEmpty()) {
            throw new RuntimeException('The imported users must have active accounts and recipient wallets.');
        }

        $cards = TopUpCard::query()
            ->where('status', TopUpCardStatus::Active->value)
            ->orderBy('batch_id')
            ->orderBy('id')
            ->get();

        $invalidCard = $cards->first(
            fn (TopUpCard $card): bool => $card->redeemed_at !== null ||
                $card->redeemed_by !== null ||
                $card->ledger_transaction_id !== null ||
                $card->pin_encrypted === null,
        );

        if ($invalidCard !== null) {
            throw new RuntimeException("Active top-up card {$invalidCard->id} has incomplete redemption data.");
        }

        foreach ($cards as $card) {
            $actor = $users->random();
            $recipient = $recipients->random();
            $result = $redemption->redeem(
                user: $actor,
                phone: (string) $recipient->phone,
                pin: Crypt::decryptString($card->pin_encrypted),
                idempotencyKey: "seed:top-up-card:{$card->id}",
            );

            if ($result['http_status'] !== 200) {
                $code = $result['body']['code'] ?? 'unknown';

                throw new RuntimeException(
                    "Top-up redemption failed for card {$card->id} (HTTP {$result['http_status']}, code {$code}).",
                );
            }
        }

        $this->command?->info("Created ledger-backed redemptions for {$cards->count()} cards across all batches.");
    }
}
