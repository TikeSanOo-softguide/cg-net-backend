<?php

namespace Tests\Feature;

use App\Enums\BillPaymentStatus;
use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Enums\PackageOrderStatus;
use App\Models\Admin;
use App\Models\BillPayment;
use App\Models\CgNetProduct;
use App\Models\CustomerPackage;
use App\Models\LedgerTransaction;
use App\Models\PackageOrder;
use App\Models\User;
use App\Models\Wallet;
use App\Services\BroarbandAccount\AccountInfoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_report_shows_date_scoped_status_counts(): void
    {
        User::factory()->create([
            'name' => 'Active Customer',
            'status' => 'active',
            'created_at' => '2026-09-10 10:00:00',
        ]);
        User::factory()
            ->suspended()
            ->create([
                'name' => 'Suspended Customer',
                'created_at' => '2026-09-12 10:00:00',
            ]);
        User::factory()->create(['created_at' => '2026-08-01 10:00:00']);

        $this->actingAs(Admin::factory()->create(), 'web')
            ->get('/reports/customers?from=2026-09-01&to=2026-09-30')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->component('Reports/CustomerReports/Index')
                    ->where('summary.total_users', 2)
                    ->where('summary.active_users', 1)
                    ->where('summary.suspended_users', 1)
                    ->where('summary.connected_users', 0)
                    ->where('summary.not_connected_users', 2)
                    ->has('customer_growth', 5)
                    ->where('customer_growth.0.label', '2026')
                    ->where('customer_growth.0.customers', 3)
                    ->where('customer_growth.4.label', '2030'),
            );
    }

    public function test_customer_report_can_filter_by_year(): void
    {
        User::factory()->create(['created_at' => '2026-05-10 10:00:00']);
        User::factory()->create(['created_at' => '2025-05-10 10:00:00']);

        $this->actingAs(Admin::factory()->create(), 'web')
            ->get('/reports/customers?mode=yearly&year=2026')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('filters.mode', 'yearly')
                    ->where('filters.year', '2026')
                    ->where('summary.total_users', 1)
                    ->where('summary.active_users', 1)
                    ->where('summary.suspended_users', 0),
            );
    }

    public function test_customer_report_includes_broadband_and_wallet_point_totals(): void
    {
        $connectedUser = User::factory()->create([
            'broadband_account_number' => 'BB-123456',
            'created_at' => '2026-09-29 10:00:00',
        ]);
        Wallet::factory()->create([
            'user_id' => $connectedUser->id,
            'balance' => 1250,
        ]);
        User::factory()->create([
            'broadband_account_number' => null,
            'created_at' => '2026-09-28 10:00:00',
        ]);

        $this->actingAs(Admin::factory()->create(), 'web')
            ->get('/reports/customers?mode=yearly&year=2026')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('summary.connected_users', 1)
                    ->where('summary.total_wallet_points', 1250)
                    ->where('summary.not_connected_users', 1),
            );
    }

    public function test_customer_service_distribution_uses_user_types_and_network_charts_count_payments_and_bindings(): void
    {
        $accountInfoService = $this->mock(AccountInfoService::class);
        $accountInfoService
            ->shouldReceive('findAccount')
            ->twice()
            ->andReturn(null);

        $catalogUser = User::factory()->create(['service_type' => 'CG Router']);
        $snapshotUser = User::factory()->create(['service_type' => 'FTTH']);
        $catalogFallbackUser = User::factory()->create(['service_type' => 'CG Router']);
        User::factory()->create(['service_type' => 'CG Router']);
        User::factory()->create(['service_type' => 'CG']);
        User::factory()->create(['service_type' => 'cg router']);
        User::factory()->create(['service_type' => 'CG Router', 'broadband_account_number' => 'CG123456']);
        User::factory()->create(['service_type' => 'FTTH', 'broadband_account_number' => 'FTTH123456']);
        $order = PackageOrder::query()->create([
            'user_id' => $catalogUser->id,
            'product_id' => 'ftth-100',
            'snapshot' => ['product_line' => 'Legacy network label'],
        ]);
        CustomerPackage::query()->create([
            'user_id' => $catalogUser->id,
            'package_order_id' => $order->id,
            'starts_at' => now(),
            'expires_at' => now()->addMonth(),
            'status' => 'active',
        ]);
        CgNetProduct::query()->create([
            'type' => 'FTTH',
            'product_id' => 'ftth-100',
            'product_name' => 'FTTH 100M',
            'product_price' => 100,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'Myanmar Network',
            'product_line_en' => 'Myanmar Network',
            'product_speed' => '100M',
        ]);
        $fallbackOrder = PackageOrder::query()->create([
            'user_id' => $catalogFallbackUser->id,
            'product_id' => 'unknown-type-product',
            'snapshot' => ['product_line' => 'Legacy network label'],
        ]);
        CustomerPackage::query()->create([
            'user_id' => $catalogFallbackUser->id,
            'package_order_id' => $fallbackOrder->id,
            'starts_at' => now(),
            'expires_at' => now()->addMonth(),
            'status' => 'active',
        ]);
        CgNetProduct::query()->create([
            'type' => '',
            'product_id' => 'unknown-type-product',
            'product_name' => 'Legacy package',
            'product_price' => 100,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'Myanmar Network',
            'product_speed' => '100M',
        ]);
        $snapshotOrder = PackageOrder::query()->create([
            'user_id' => $snapshotUser->id,
            'product_id' => 'removed-product',
            'snapshot' => ['product_line' => 'Legacy network label'],
        ]);
        $snapshotWallet = Wallet::factory()->create(['user_id' => $snapshotUser->id]);
        $snapshotTransaction = LedgerTransaction::factory()->create([
            'wallet_id' => $snapshotWallet->id,
            'type' => LedgerTransactionType::FtthBill,
            'status' => LedgerTransactionStatus::Completed,
        ]);
        BillPayment::query()->create([
            'ledger_transaction_id' => $snapshotTransaction->id,
            'service_type' => 'FTTH',
            'product_id' => 'removed-product',
            'snapshot' => ['product_line' => 'Legacy network label'],
            'status' => BillPaymentStatus::Completed,
        ]);
        CustomerPackage::query()->create([
            'user_id' => $snapshotUser->id,
            'package_order_id' => $snapshotOrder->id,
            'starts_at' => now(),
            'expires_at' => now()->addMonth(),
            'status' => 'active',
        ]);
        CgNetProduct::query()->create([
            'type' => 'FTTH',
            'product_id' => 'unused-network-product',
            'product_name' => 'Unused network package',
            'product_price' => 100,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'Unused network',
            'product_speed' => '100M',
        ]);

        $this->actingAs(Admin::factory()->create(), 'web')
            ->get('/reports/customers?from=2025-01-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('summary.total_users', 8)
                    ->where('service_distribution.0.name', 'CG Router')
                    ->where('service_distribution.0.value', 6)
                    ->where('service_distribution.1.name', 'FTTH')
                    ->where('service_distribution.1.value', 2)
                    ->where('network_distributions.ftth', fn($items) => collect($items)->every(
                        fn($item) => $item['name'] !== 'Unknown' && array_keys($item) === ['name', 'value'],
                    ))
                    ->where('network_distributions.ftth.0.name', 'Myanmar Network')
                    ->where('network_distributions.ftth.0.value', 0)
                    ->where('network_distributions.ftth.1.name', 'Unused network')
                    ->where('network_distributions.ftth.1.value', 0)
                    ->where('network_distributions.cg_router', [])
                    ->where('network_distributions.cg_net', []),
            );
    }

    public function test_customer_service_distribution_groups_unrecognized_service_types_as_unknown(): void
    {
        config(['cache.default' => 'array']);
        Cache::flush();
        $this->mock(AccountInfoService::class)
            ->shouldReceive('findAccount')
            ->once()
            ->with('CG Router', 'CG00000123')
            ->andReturn(null);

        User::factory()->create(['service_type' => 'legacy-service']);
        User::factory()->create(['service_type' => 'OTHER']);
        User::factory()->create(['service_type' => 'cg router']);
        User::factory()->create(['service_type' => 'ftth']);
        User::factory()->create([
            'service_type' => null,
            'broadband_account_number' => 'CG00000123',
        ]);

        $this->actingAs(Admin::factory()->create(), 'web')
            ->get('/reports/customers?from=2025-01-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('summary.total_users', 5)
                    ->where('service_distribution.0.name', 'Unknown')
                    ->where('service_distribution.0.value', 3)
                    ->where('service_distribution.1.name', 'CG Router')
                    ->where('service_distribution.1.value', 1)
                    ->where('service_distribution.2.name', 'FTTH')
                    ->where('service_distribution.2.value', 1),
            );
    }

    public function test_bound_ftth_customer_is_included_without_a_bill_payment(): void
    {
        config(['cache.default' => 'array']);
        Cache::flush();
        $user = User::factory()->create([
            'service_type' => 'FTTH',
            'broadband_account_number' => '12345678',
            'created_at' => '2026-09-10 10:00:00',
        ]);
        $this->mock(AccountInfoService::class)
            ->shouldReceive('findAccount')
            ->once()
            ->andReturn(['account' => '12345678', 'productID' => 'ftth-bound-product']);
        CgNetProduct::query()->create([
            'type' => 'FTTH',
            'product_id' => 'ftth-bound-product',
            'product_name' => 'FTTH 100M',
            'product_price' => 100,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'FTTH Home',
            'product_line_en' => 'FTTH Home',
            'product_speed' => '100M',
        ]);

        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'web')
            ->get('/reports/customers?from=2025-01-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('summary.total_users', 1)
                    ->where('network_distributions.ftth.0.name', 'FTTH Home')
                    ->where('network_distributions.ftth.0.value', 1)
                    ->where('network_distributions.cg_net', [])
                    ->where('network_distributions.cg_router', []),
            );

        $this->actingAs($admin, 'web')
            ->get('/reports/customers?from=2025-01-01&to=2027-01-01')
            ->assertOk();
    }

    public function test_unbound_ftth_customer_with_completed_bill_payment_is_counted_from_history(): void
    {
        $user = User::factory()->create([
            'service_type' => 'FTTH',
            'broadband_account_number' => null,
            'created_at' => '2026-09-10 10:00:00',
        ]);
        $wallet = Wallet::factory()->create(['user_id' => $user->id]);
        $transaction = LedgerTransaction::factory()->create([
            'wallet_id' => $wallet->id,
            'type' => LedgerTransactionType::FtthBill,
            'status' => LedgerTransactionStatus::Completed,
        ]);
        BillPayment::query()->create([
            'ledger_transaction_id' => $transaction->id,
            'service_type' => 'FTTH',
            'product_id' => 'ftth-bill-product',
            'snapshot' => ['product_line' => 'Legacy snapshot network'],
            'status' => BillPaymentStatus::Completed,
        ]);
        CgNetProduct::query()->create([
            'type' => 'FTTH',
            'product_id' => 'ftth-bill-product',
            'product_name' => 'FTTH 100M',
            'product_price' => 100,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'FTTH Customer Network',
            'product_line_en' => 'FTTH Customer Network',
            'product_speed' => '100M',
        ]);

        $this->actingAs(Admin::factory()->create(), 'web')
            ->get('/reports/customers?from=2025-01-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('summary.total_users', 1)
                    ->where('summary.connected_users', 0)
                    ->where('network_distributions.ftth.0.name', 'FTTH Customer Network')
                    ->where('network_distributions.ftth.0.value', 1),
            );
    }

    public function test_customer_cg_network_distribution_uses_completed_cg_ledger_transaction_and_wallet_user(): void
    {
        $user = User::factory()->create([
            'service_type' => 'CG',
            'created_at' => '2026-09-10 10:00:00',
        ]);
        $wallet = Wallet::factory()->create(['user_id' => $user->id]);
        $transaction = LedgerTransaction::factory()->create([
            'wallet_id' => $wallet->id,
            'type' => LedgerTransactionType::CgBill,
            'status' => LedgerTransactionStatus::Completed,
        ]);
        BillPayment::query()->create([
            'ledger_transaction_id' => $transaction->id,
            'service_type' => 'CG',
            'product_id' => 'cg-ledger-product',
            'snapshot' => ['product_line' => 'Old CG line'],
            'status' => BillPaymentStatus::Completed,
        ]);
        CgNetProduct::query()->create([
            'type' => 'CG',
            'product_id' => 'cg-ledger-product',
            'product_name' => 'CG package',
            'product_price' => 100,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'CG Customer Network',
            'product_line_en' => 'CG Customer Network',
            'product_speed' => '100M',
        ]);

        $this->actingAs(Admin::factory()->create(), 'web')
            ->get('/reports/customers?from=2025-01-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('summary.total_users', 1)
                    ->where('network_distributions.cg_router.0.name', 'CG Customer Network')
                    ->where('network_distributions.cg_router.0.value', 1)
                    ->where('network_distributions.ftth', [])
                    ->where('network_distributions.cg_net', []),
            );
    }

    public function test_customer_network_distribution_uses_package_catalog_type_independent_of_account_binding(): void
    {
        $products = [
            [
                'service_type' => 'FTTH',
                'catalog_type' => 'FTTH',
                'product_id' => 'ftth-package-order-product',
                'line' => 'FTTH Package Line',
            ],
            [
                'service_type' => 'CG',
                'catalog_type' => 'CG',
                'product_id' => 'cg-package-order-product',
                'line' => 'CG Package Line',
            ],
            [
                'service_type' => 'CG Router',
                'catalog_type' => 'CG',
                'product_id' => 'cg-router-package-order-product',
                'line' => 'CG Router Package Line',
            ],
            [
                'service_type' => 'FTTH',
                'account_number' => 'FTTH-BOUND-ACCOUNT',
                'catalog_type' => 'CG_NET',
                'product_id' => 'cg-net-package-order-product',
                'line' => 'CG-NET Package Line',
            ],
            [
                'service_type' => null,
                'catalog_type' => 'CG_NET',
                'product_id' => 'cg-net-unbound-package-order-product',
                'line' => 'CG-NET Unbound Package Line',
            ],
            [
                'service_type' => 'CG Router',
                'account_number' => 'CG-BOUND-ACCOUNT',
                'catalog_type' => 'CG_NET',
                'product_id' => 'cg-net-router-bound-package-order-product',
                'line' => 'CG-NET Router Bound Package Line',
            ],
        ];


        foreach ($products as $productData) {
            $user = User::factory()->create([
                'service_type' => $productData['service_type'],
                'broadband_account_number' => $productData['account_number'] ?? null,
                'created_at' => '2026-09-10 10:00:00',
            ]);
            PackageOrder::query()->create([
                'user_id' => $user->id,
                'status' => PackageOrderStatus::Completed,
                'product_id' => $productData['product_id'],
                'snapshot' => ['product_line' => $productData['line']],
            ]);
            CgNetProduct::query()->create([
                'type' => $productData['catalog_type'],
                'product_id' => $productData['product_id'],
                'product_name' => $productData['line'],
                'product_price' => 100,
                'month_cycle' => 1,
                'month_cycle_unit' => '月',
                'product_line' => $productData['line'],
                'product_line_en' => $productData['line'],
                'product_speed' => '100M',
            ]);
        }

        $accountInfoService = $this->mock(AccountInfoService::class);
        $accountInfoService
            ->shouldReceive('findAccount')
            ->twice()
            ->andReturnUsing(
                fn(string $serviceType, string $account) => $account === 'FTTH-BOUND-ACCOUNT'
                    ? ['productID' => 'ftth-bound-product']
                    : ['productID' => 'cg-router-bound-product'],
            );

        foreach ([
            [
                'type' => 'FTTH',
                'product_id' => 'ftth-bound-product',
                'product_line' => 'Bound FTTH Line',
            ],
            [
                'type' => 'CG',
                'product_id' => 'cg-router-bound-product',
                'product_line' => 'Bound CG Router Line',
            ],
        ] as $bindingProduct) {
            CgNetProduct::query()->create([
                'type' => $bindingProduct['type'],
                'product_id' => $bindingProduct['product_id'],
                'product_name' => $bindingProduct['product_line'],
                'product_price' => 100,
                'month_cycle' => 1,
                'month_cycle_unit' => '月',
                'product_line' => $bindingProduct['product_line'],
                'product_line_en' => $bindingProduct['product_line'],
                'product_speed' => '100M',
            ]);
        }

        $this->actingAs(Admin::factory()->create(), 'web')
            ->get('/reports/customers?from=2025-01-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('summary.total_users', 6)
                    ->where('network_distributions.ftth', fn ($items) => collect($items)->sum('value') === 2)
                    ->where('network_distributions.ftth', fn ($items) => collect($items)
                        ->pluck('name')
                        ->sort()
                        ->values()
                        ->all() === ['Bound FTTH Line', 'FTTH Package Line'])
                    ->where('network_distributions.cg_router', fn ($items) => collect($items)->sum('value') === 3)
                    ->where('network_distributions.cg_router', fn ($items) => collect($items)
                        ->pluck('name')
                        ->sort()
                        ->values()
                        ->all() === ['Bound CG Router Line', 'CG Package Line', 'CG Router Package Line'])
                    ->where('network_distributions.cg_net', fn ($items) => collect($items)->sum('value') === 3)
                    ->where('network_distributions.cg_net', fn ($items) => collect($items)
                        ->pluck('name')
                        ->sort()
                        ->values()
                        ->all() === [
                            'CG-NET Package Line',
                            'CG-NET Router Bound Package Line',
                            'CG-NET Unbound Package Line',
                        ]),
            );
    }
}
