<?php

namespace Database\Seeders;

use App\Enums\CustomerPackageStatus;
use App\Enums\LedgerAccountCode;
use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Enums\PackageOrderStatus;
use App\Enums\TransactionIdPrefix;
use App\Enums\UserStatus;
use App\Enums\WalletActorType;
use App\Enums\WalletStatus;
use App\Models\CgNetProduct;
use App\Models\CustomerPackage;
use App\Models\LedgerTransaction;
use App\Models\PackageOrder;
use App\Models\User;
use App\Services\Ledger\LedgerPoster;
use App\Services\Order\OrderNumberGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PackageOrderSeeder extends Seeder
{
    private const PRODUCT_IDS = [
        3, 73, 77, 148, 121, 122, 123, 76, 124, 125, 100, 101, 127, 162, 165, 166, 156, 157, 163, 158, 149, 152, 164,
        151, 78, 209, 210, 211, 214, 215, 216, 217, 218, 219, 220, 221, 222, 223, 225, 249, 240, 246, 243, 245, 273,
        261, 262,
    ];

    public function run(LedgerPoster $ledger, OrderNumberGenerator $orderNumbers): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Package order seed data must not be run in production.');
        }

        $products = CgNetProduct::query()->whereIn('id', self::PRODUCT_IDS)->orderBy('id')->get();
        $missingProductIds = array_values(array_diff(self::PRODUCT_IDS, $products->modelKeys()));

        if ($missingProductIds !== []) {
            throw new RuntimeException('CG-Net package catalog rows are missing: ' . implode(', ', $missingProductIds));
        }

        foreach ($products as $product) {
            if (
                (float) $product->product_price < 1 ||
                (int) $product->month_cycle < 1 ||
                !in_array($product->month_cycle_unit, ['月', '天'], true)
            ) {
                throw new RuntimeException("CG-Net package {$product->id} has invalid purchase details.");
            }
        }

        $buyers = User::query()
            ->where('status', UserStatus::Active->value)
            ->with('wallet')
            ->get()
            ->filter(fn(User $user): bool => $user->wallet?->status === WalletStatus::Active)
            ->values();

        if ($buyers->isEmpty()) {
            throw new RuntimeException('Active users with active wallets are required to seed package orders.');
        }

        foreach ($products as $index => $product) {
            $this->seedProductOrder(
                $product,
                $buyers[$index % $buyers->count()],
                $ledger,
                $orderNumbers,
            );
        }

        $this->command?->info('Created ledger-backed package orders for ' . $products->count() . ' CG-Net products.');
    }

    private function seedProductOrder(
        CgNetProduct $product,
        User $user,
        LedgerPoster $ledger,
        OrderNumberGenerator $orderNumbers,
    ): void {
        $idempotencyKey = 'seed:cg-net-package-order:' . $product->id;
        $existing = LedgerTransaction::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing !== null) {
            $order = PackageOrder::query()->where('ledger_transaction_id', $existing->id)->first();

            if (
                $order === null ||
                $order->product_id !== $product->product_id ||
                (float) $existing->amount !== (float) $product->product_price ||
                $existing->type !== LedgerTransactionType::WifiPackage ||
                $existing->status !== LedgerTransactionStatus::Completed
            ) {
                throw new RuntimeException("Existing seed transaction for CG-Net package {$product->id} is inconsistent.");
            }

            return;
        }

        DB::transaction(function () use ($product, $user, $ledger, $orderNumbers, $idempotencyKey): void {
            $wallet = $user->wallet()->lockForUpdate()->firstOrFail();
            $price = round((float) $product->product_price, 2);

            if ((float) $wallet->balance < $price) {
                $ledger->creditWallet(
                    wallet: $wallet,
                    amount: round($price - (float) $wallet->balance, 2),
                    contraAccount: LedgerAccountCode::AdjustmentExpense,
                    type: LedgerTransactionType::Adjustment,
                    status: LedgerTransactionStatus::Completed,
                    idempotencyKey: 'seed:cg-net-package-order:funding:' . $product->id,
                    actorType: WalletActorType::System,
                    note: 'Seed package order wallet funding.',
                );
            }

            $account = $this->newUniqueAccount();
            $password = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $startedAt = now();
            $termCycle = (int) $product->month_cycle;
            $termCycleUnit = (string) $product->month_cycle_unit;

            $transaction = $ledger->debitWallet(
                wallet: $wallet->fresh(),
                amount: $price,
                contraAccount: LedgerAccountCode::PackageRevenue,
                type: LedgerTransactionType::WifiPackage,
                status: LedgerTransactionStatus::Completed,
                idempotencyKey: $idempotencyKey,
                actorType: WalletActorType::User,
                actorId: $user->id,
                transactionIdPrefix: TransactionIdPrefix::BuyPackage,
            );

            $order = PackageOrder::query()->create([
                'user_id' => $user->id,
                'package_id' => null,
                'ledger_transaction_id' => $transaction->id,
                'status' => PackageOrderStatus::Completed,
                'completed_at' => $startedAt,
                'order_no' => $orderNumbers->generate($startedAt),
                'account' => $account,
                'activation_password' => $password,
                'product_id' => $product->product_id,
                'product_price' => $price,
                'snapshot' => [
                    'price' => $price,
                    'term_months' => $termCycleUnit === '月' ? $termCycle : null,
                    'term_cycle' => $termCycle,
                    'term_cycle_unit' => $termCycleUnit,
                    'product_id' => $product->product_id,
                    'product_name' => $product->product_name,
                    'product_price' => $price,
                    'product_line' => $product->product_line,
                    'product_speed' => $product->product_speed,
                    'total_data' => $product->total_data,
                    'month_cycle_unit' => $termCycleUnit,
                    'installation_fee' => $product->installation_fee,
                ],
            ]);

            CustomerPackage::query()->create([
                'user_id' => $user->id,
                'package_id' => null,
                'package_order_id' => $order->id,
                'username' => $account,
                'password' => $password,
                'starts_at' => $startedAt,
                'expires_at' => $termCycleUnit === '月'
                    ? $startedAt->copy()->addMonths($termCycle)
                    : $startedAt->copy()->addDays($termCycle),
                'status' => CustomerPackageStatus::Active,
            ]);
        });
    }

    private function newUniqueAccount(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $account = 'G' . str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);

            if (
                !PackageOrder::query()->where('account', $account)->exists() &&
                !CustomerPackage::query()->where('username', $account)->exists()
            ) {
                return $account;
            }
        }

        throw new RuntimeException('Unable to reserve a unique seeded package account.');
    }
}
