<?php

namespace Tests\Feature;

use App\Enums\BillPaymentStatus;
use App\Enums\LedgerAccountType;
use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Enums\PackageOrderStatus;
use App\Models\BillPayment;
use App\Models\CgNetProduct;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\PackageOrder;
use App\Models\TopUpCard;
use App\Models\User;
use App\Models\Wallet;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionHistoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_cursor_paginate_only_their_transaction_history(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::factory()->for($user)->create();
        $otherUser = User::factory()->create();
        $otherWallet = Wallet::factory()->for($otherUser)->create();

        $ownTransactions = LedgerTransaction::factory()
            ->count(3)
            ->for($wallet)
            ->create();
        $otherTransaction = LedgerTransaction::factory()
            ->for($otherWallet)
            ->create();

        $token = $user->createToken('test')->plainTextToken;
        $response = $this->withToken($token, 'Bearer')
            ->getJson('/api/customer/transactions?per_page=2')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonCount(2, 'data');

        $firstPageIds = collect($response->json('data'))->pluck('id');
        $this->assertCount(2, $firstPageIds->intersect($ownTransactions->pluck('id')));
        $this->assertNotContains($otherTransaction->id, $firstPageIds);

        parse_str((string) parse_url($response->json('links.next'), PHP_URL_QUERY), $nextPageQuery);
        $this->assertArrayHasKey('cursor', $nextPageQuery);

        $secondPageIds = collect(
            $this->withToken($token, 'Bearer')
                ->getJson('/api/customer/transactions?'.http_build_query($nextPageQuery))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->json('data'),
        )->pluck('id');

        $this->assertCount(3, $firstPageIds->merge($secondPageIds)->unique());
        $this->assertNotContains($otherTransaction->id, $secondPageIds);
    }

    public function test_transaction_history_includes_title_and_description_codes(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::factory()->for($user)->create();

        LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::Topup,
            'status' => LedgerTransactionStatus::Completed,
        ]);
        LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::WifiPackage,
            'status' => LedgerTransactionStatus::Completed,
        ]);
        LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::WifiPackage,
            'status' => LedgerTransactionStatus::Processing,
        ]);
        LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::WifiPackage,
            'status' => LedgerTransactionStatus::Review,
        ]);
        LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::WifiPackage,
            'status' => LedgerTransactionStatus::Failed,
        ]);
        LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::FtthBill,
            'status' => LedgerTransactionStatus::Failed,
        ]);
        LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::FtthBill,
            'status' => LedgerTransactionStatus::Completed,
        ]);
        LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::CgBill,
            'status' => LedgerTransactionStatus::Processing,
        ]);
        LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::FtthBill,
            'status' => LedgerTransactionStatus::Review,
        ]);
        LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::Refund,
            'status' => LedgerTransactionStatus::Completed,
        ]);
        LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::Adjustment,
            'status' => LedgerTransactionStatus::Completed,
        ]);

        $codes = collect(
            $this->withToken($user->createToken('test')->plainTextToken, 'Bearer')
                ->getJson('/api/customer/transactions')
                ->assertOk()
                ->json('data'),
        )->mapWithKeys(fn (array $row) => [$row['type'].':'.$row['status'] => [
            $row['title_code'],
            $row['description_code'],
        ]]);

        $this->assertSame(['MSG-TOPUP-010', 'MSG-TOPUP-010'], $codes['topup:completed']);
        $this->assertSame(['MSG-PKG-005', 'MSG-PKG-005'], $codes['wifi_package:completed']);
        $this->assertSame(['MSG-PKG-008', 'MSG-PKG-008'], $codes['wifi_package:processing']);
        $this->assertSame(['MSG-PKG-014', 'MSG-PKG-014'], $codes['wifi_package:review']);
        $this->assertSame(['MSG-PKG-007', 'MSG-PKG-007'], $codes['wifi_package:failed']);
        $this->assertSame(['MSG-FTTH-008', 'MSG-FTTH-008'], $codes['ftth_bill:completed']);
        $this->assertSame(['MSG-FTTH-009', 'MSG-FTTH-009'], $codes['ftth_bill:failed']);
        $this->assertSame(['MSG-FTTH-010', 'MSG-FTTH-010'], $codes['cg_bill:processing']);
        $this->assertSame(['MSG-FTTH-015', 'MSG-FTTH-015'], $codes['ftth_bill:review']);
        $this->assertSame(['MSG-WLT-001', 'MSG-WLT-001'], $codes['refund:completed']);
        $this->assertSame(['MSG-WLT-002', 'MSG-WLT-002'], $codes['adjustment:completed']);
    }

    public function test_related_records_use_the_ledger_transaction_created_at_clock(): void
    {
        $this->travelTo(Carbon::parse('2026-11-20 08:00:00', config('app.timezone')), function (): void {
            $user = User::factory()->create();
            $billTransaction = LedgerTransaction::factory()->create([
                'type' => LedgerTransactionType::FtthBill,
            ]);
            $billPayment = BillPayment::query()->create([
                'ledger_transaction_id' => $billTransaction->id,
                'status' => BillPaymentStatus::Processing,
            ]);
            $packageTransaction = LedgerTransaction::factory()->create([
                'type' => LedgerTransactionType::WifiPackage,
            ]);
            $packageOrder = PackageOrder::query()->create([
                'user_id' => $user->id,
                'ledger_transaction_id' => $packageTransaction->id,
                'status' => PackageOrderStatus::Processing,
            ]);

            $this->assertSame(
                $billTransaction->created_at->toDateTimeString(),
                $billPayment->created_at->toDateTimeString(),
            );
            $this->assertSame(
                $packageTransaction->created_at->toDateTimeString(),
                $packageOrder->created_at->toDateTimeString(),
            );
        });
    }

    public function test_transaction_detail_returns_type_specific_fields_for_the_owner(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::factory()->for($user)->create();
        $other = User::factory()->create();
        $otherWallet = Wallet::factory()->for($other)->create();
        $token = $user->createToken('test')->plainTextToken;

        $topup = LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::Topup,
            'status' => LedgerTransactionStatus::Completed,
            'amount' => 10000,
        ]);
        TopUpCard::factory()->create([
            'serial_no' => '1234567890123456',
            'ledger_transaction_id' => $topup->id,
            'redeemed_by' => $user->id,
        ]);

        $package = LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::WifiPackage,
            'status' => LedgerTransactionStatus::Completed,
            'amount' => 50000,
        ]);
        PackageOrder::query()->create([
            'user_id' => $user->id,
            'ledger_transaction_id' => $package->id,
            'status' => PackageOrderStatus::Completed,
            'product_id' => 'pkg-20',
            'product_price' => 50000,
            'snapshot' => [
                'product_id' => 'pkg-20',
                'product_name' => 'Home 20',
                'product_speed' => '20Mbps',
                'total_data' => '12G',
            ],
        ]);
        CgNetProduct::query()->create([
            'type' => 'CG_NET',
            'product_id' => 'pkg-20',
            'product_name' => 'Home 20',
            'product_name_en' => 'Customized Home 20',
            'product_name_my' => 'စိတ်ကြိုက် Home 20',
            'product_name_zh' => '自定义 Home 20',
            'product_price' => 50000,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'CG-NET',
            'product_line_en' => 'Customized line',
            'product_line_my' => 'စိတ်ကြိုက်လိုင်း',
            'product_line_zh' => '自定义线路',
            'product_speed' => '20Mbps',
            'is_active' => false,
            'is_available' => true,
        ]);

        $bill = LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::FtthBill,
            'status' => LedgerTransactionStatus::Completed,
            'amount' => 15000,
        ]);
        BillPayment::query()->create([
            'ledger_transaction_id' => $bill->id,
            'broadband_account_number' => '10001234',
            'order_no' => 'FTTH-DETAIL-1',
            'service_type' => 'FTTH',
            'product_id' => 'ftth-100',
            'product_price' => 15000,
            'remark' => 'April bill',
            'snapshot' => [
                'product_name' => 'FTTH 100M',
                'product_speed' => '100M',
            ],
            'status' => BillPaymentStatus::Completed,
            'confirmed_at' => now(),
        ]);

        $foreign = LedgerTransaction::factory()->for($otherWallet)->create([
            'type' => LedgerTransactionType::Topup,
            'status' => LedgerTransactionStatus::Completed,
        ]);

        $this->withToken($token, 'Bearer')
            ->getJson('/api/customer/transactions/'.$topup->id)
            ->assertOk()
            ->assertJsonPath('data.serial_masked', '1234****3456')
            ->assertJsonPath('data.title_code', 'MSG-TOPUP-010')
            ->assertJsonMissingPath('data.pin')
            ->assertJsonMissingPath('data.serial_no');

        $this->withToken($token, 'Bearer')
            ->getJson('/api/customer/transactions/'.$package->id)
            ->assertOk()
            ->assertJsonPath('data.package.product_id', 'pkg-20')
            ->assertJsonPath('data.package.product_name', 'Home 20')
            ->assertJsonPath('data.package.product_name_en', 'Customized Home 20')
            ->assertJsonPath('data.package.product_name_my', 'စိတ်ကြိုက် Home 20')
            ->assertJsonPath('data.package.product_name_zh', '自定义 Home 20')
            ->assertJsonPath('data.package.product_line_en', 'Customized line')
            ->assertJsonMissingPath('data.package.productNameEn')
            ->assertJsonMissingPath('data.package.display_color')
            ->assertJsonMissingPath('data.package.is_special')
            ->assertJsonMissingPath('data.package.sort_order')
            ->assertJsonPath('data.package.product_speed', '20Mbps')
            ->assertJsonPath('data.package.total_data', '12G')
            ->assertJsonPath('data.title_code', 'MSG-PKG-005');

        $this->withToken($token, 'Bearer')
            ->getJson('/api/customer/transactions/'.$bill->id)
            ->assertOk()
            ->assertJsonPath('data.account', '10001234')
            ->assertJsonPath('data.service_type', 'FTTH')
            ->assertJsonPath('data.remark', 'April bill')
            ->assertJsonPath('data.package.product_name', 'FTTH 100M')
            ->assertJsonPath('data.package.product_speed', '100M')
            ->assertJsonPath('data.title_code', 'MSG-FTTH-008');

        $this->withToken($token, 'Bearer')
            ->getJson('/api/customer/transactions/'.$foreign->id)
            ->assertNotFound()
            ->assertJsonPath('code', 'MSG-SYS-004');
    }

    public function test_transaction_detail_requires_authentication(): void
    {
        $this->getJson('/api/customer/transactions/1')->assertUnauthorized();
    }

    public function test_transaction_history_does_not_include_package_details(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::factory()->for($user)->create();
        $package = LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::WifiPackage,
            'status' => LedgerTransactionStatus::Completed,
        ]);
        PackageOrder::query()->create([
            'user_id' => $user->id,
            'ledger_transaction_id' => $package->id,
            'status' => PackageOrderStatus::Completed,
            'product_id' => 'pkg-20',
            'product_price' => 50000,
            'snapshot' => [
                'product_name' => 'Home Fiber 50M',
                'product_price' => 50000,
                'product_line' => 'CG-NET',
                'product_speed' => '50Mbps',
                'term_cycle' => 30,
                'term_cycle_unit' => '天',
                'total_data' => '12G',
            ],
        ]);
        $this->withToken($user->createToken('test')->plainTextToken, 'Bearer')
            ->getJson('/api/customer/transactions')
            ->assertOk()
            ->assertJsonMissingPath('data.0.package');
    }

    public function test_transaction_summary_returns_month_in_and_out_for_the_wallet(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::factory()->for($user)->create();
        $account = LedgerAccount::query()->create([
            'code' => 'WLT-'.$wallet->id,
            'name' => 'Wallet',
            'type' => LedgerAccountType::Liability,
            'wallet_id' => $wallet->id,
        ]);
        $in = LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::Topup,
            'amount' => 1000,
            'created_at' => Carbon::parse('2026-12-05 10:00:00'),
        ]);
        $out = LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::WifiPackage,
            'amount' => 250,
            'created_at' => Carbon::parse('2026-12-08 10:00:00'),
        ]);
        $outside = LedgerTransaction::factory()->for($wallet)->create([
            'type' => LedgerTransactionType::Topup,
            'amount' => 500,
            'created_at' => Carbon::parse('2026-11-20 10:00:00'),
        ]);
        LedgerEntry::query()->insert([
            [
                'ledger_transaction_id' => $in->id,
                'ledger_account_id' => $account->id,
                'wallet_id' => $wallet->id,
                'debit' => 0,
                'credit' => 1000,
                'line_no' => 1,
                'created_at' => $in->created_at,
            ],
            [
                'ledger_transaction_id' => $out->id,
                'ledger_account_id' => $account->id,
                'wallet_id' => $wallet->id,
                'debit' => 250,
                'credit' => 0,
                'line_no' => 1,
                'created_at' => $out->created_at,
            ],
            [
                'ledger_transaction_id' => $outside->id,
                'ledger_account_id' => $account->id,
                'wallet_id' => $wallet->id,
                'debit' => 0,
                'credit' => 500,
                'line_no' => 1,
                'created_at' => $outside->created_at,
            ],
        ]);

        $this->withToken($user->createToken('test')->plainTextToken, 'Bearer')
            ->getJson('/api/customer/transactions/summary?from=2026-12-01&to=2026-12-31')
            ->assertOk()
            ->assertJsonPath('data.in', 1000)
            ->assertJsonPath('data.out', 250);
    }

    public function test_transaction_history_requires_authentication(): void
    {
        $this->getJson('/api/customer/transactions')->assertUnauthorized();
    }

    public function test_transaction_history_validates_page_size(): void
    {
        $user = User::factory()->create();

        $this->withToken($user->createToken('test')->plainTextToken, 'Bearer')
            ->getJson('/api/customer/transactions?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }
}
