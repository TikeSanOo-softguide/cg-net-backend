<?php

namespace Tests\Feature;

use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Enums\PackageOrderStatus;
use App\Enums\TransactionIdPrefix;
use App\Enums\UserStatus;
use App\Enums\WalletStatus;
use App\Models\CgNetProduct;
use App\Models\CustomerPackage;
use App\Models\LedgerTransaction;
use App\Models\PackageOrder;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Ledger\TransactionIdGenerator;
use App\Services\Ledger\LedgerPoster;
use App\Services\Order\OrderNumberGenerator;
use App\Services\Reports\LedgerHealthReportService;
use Database\Seeders\PackageOrderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PackageOrderSeederTest extends TestCase
{
    use RefreshDatabase;

    private const PRODUCT_IDS = [
        3, 73, 77, 148, 121, 122, 123, 76, 124, 125, 100, 101, 127, 162, 165, 166, 156, 157, 163, 158, 149, 152, 164,
        151, 78, 209, 210, 211, 214, 215, 216, 217, 218, 219, 220, 221, 222, 223, 225, 249, 240, 246, 243, 245, 273,
        261, 262,
    ];

    public function test_it_seeds_all_configured_catalog_products_with_matching_ledger_transactions_once(): void
    {
        $user = User::factory()->create(['status' => UserStatus::Active]);
        Wallet::factory()->create([
            'user_id' => $user->id,
            'balance' => 0,
            'status' => WalletStatus::Active,
        ]);

        foreach (self::PRODUCT_IDS as $id) {
            CgNetProduct::query()->forceCreate([
                'id' => $id,
                'type' => 'CG_NET',
                'product_id' => 'provider-' . $id,
                'product_name' => 'Package ' . $id,
                'product_price' => 1000,
                'month_cycle' => 1,
                'month_cycle_unit' => '月',
                'product_line' => 'CG-Net',
                'product_speed' => '100M',
                'is_active' => true,
                'is_available' => true,
            ]);
        }

        $seeder = app(PackageOrderSeeder::class);
        $seeder->run(app(LedgerPoster::class), app(OrderNumberGenerator::class));

        $orders = PackageOrder::query()->with('ledgerTransaction')->get();
        $this->assertCount(count(self::PRODUCT_IDS), $orders);
        $this->assertCount(count(self::PRODUCT_IDS), CustomerPackage::query()->get());

        foreach ($orders as $order) {
            $transaction = $order->ledgerTransaction;
            $this->assertNull($order->package_id);
            $this->assertSame(PackageOrderStatus::Completed, $order->status);
            $this->assertSame($order->product_id, $order->snapshot['product_id']);
            $this->assertSame(LedgerTransactionType::WifiPackage, $transaction->type);
            $this->assertSame(LedgerTransactionStatus::Completed, $transaction->status);
            $this->assertSame((float) $order->product_price, (float) $transaction->amount);
            $this->assertTrue(
                app(TransactionIdGenerator::class)->matches($transaction->transaction_no, TransactionIdPrefix::BuyPackage),
            );
            $this->assertSame($transaction->id, $order->ledger_transaction_id);
            $this->assertNotSame($order->order_no, $transaction->transaction_no);
        }

        $report = app(LedgerHealthReportService::class)->generate();
        $this->assertSame(0, $report['health']['source_mismatches']);

        $transactionCount = LedgerTransaction::query()->count();
        $seeder->run(app(LedgerPoster::class), app(OrderNumberGenerator::class));

        $this->assertSame($transactionCount, LedgerTransaction::query()->count());
        $this->assertCount(count(self::PRODUCT_IDS), PackageOrder::query()->get());
    }
}
