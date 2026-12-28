<?php

namespace Tests\Feature;

use App\Enums\LedgerAccountCode;
use App\Enums\LedgerAccountType;
use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Models\Admin;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Ledger\LedgerPoster;
use Database\Seeders\RolePermissionSeeder;
use App\Support\AppPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_internet_service_account_is_classified_as_revenue(): void
    {
        $account = app(LedgerPoster::class)->systemAccount(LedgerAccountCode::InternetServiceRevenue);

        $this->assertSame(LedgerAccountType::Revenue, $account->type);
        $this->assertSame('Internet service revenue', $account->name);
    }

    public function test_admin_can_credit_customer_wallet(): void
    {
        $admin = $this->adminWithWalletAdjustmentPermission();
        $customer = User::factory()->create();
        $wallet = Wallet::factory()->create(['user_id' => $customer->id, 'balance' => 1000]);
        $poster = app(LedgerPoster::class);
        $poster->ensureSystemAccounts();
        $poster->ensureCustomerLiabilityAccount($wallet);

        $this->actingAs($admin, 'web')
            ->from("/customers/{$customer->id}")
            ->post("/customers/{$customer->id}/wallet/adjust", [
                'direction' => 'credit',
                'amount' => 500,
                'note' => 'Goodwill credit',
            ])
            ->assertRedirect("/customers/{$customer->id}")
            ->assertSessionHas('success', 'customers.wallet_adjust.success');

        $this->assertSame(1500, (int) $wallet->fresh()->balance);

        $adjustment = LedgerTransaction::query()
            ->where('type', LedgerTransactionType::Adjustment)
            ->latest('id')
            ->first();

        $this->assertNotNull($adjustment);
        $this->assertSame(500, (int) $adjustment->amount);
        $this->assertSame('Goodwill credit', $adjustment->note);
        $this->assertNull($adjustment->related_transaction_id);
        $this->assertSame(LedgerTransactionStatus::Completed, $adjustment->status);
    }

    public function test_wallet_adjustment_amount_cannot_exceed_ten_thousand(): void
    {
        $admin = $this->adminWithWalletAdjustmentPermission();
        $customer = User::factory()->create();
        $wallet = Wallet::factory()->create(['user_id' => $customer->id, 'balance' => 1000]);

        $this->actingAs($admin, 'web')
            ->post("/customers/{$customer->id}/wallet/adjust", [
                'direction' => 'credit',
                'amount' => 10000,
                'note' => 'At the limit',
            ])
            ->assertSessionHas('success', 'customers.wallet_adjust.success');

        $this->actingAs($admin, 'web')
            ->from("/customers/{$customer->id}")
            ->post("/customers/{$customer->id}/wallet/adjust", [
                'direction' => 'credit',
                'amount' => 10001,
                'note' => 'Over the limit',
            ])
            ->assertRedirect("/customers/{$customer->id}")
            ->assertSessionHasErrors('amount');

        $this->assertSame(11000, (int) $wallet->fresh()->balance);
        $this->assertDatabaseCount('ledger_transactions', 1);
    }

    public function test_wallet_adjustment_permission_can_adjust_customer_wallet(): void
    {
        $admin = $this->adminWithWalletAdjustmentPermission();

        $customer = User::factory()->create();
        $wallet = Wallet::factory()->create(['user_id' => $customer->id, 'balance' => 1000]);
        $poster = app(LedgerPoster::class);
        $poster->ensureSystemAccounts();
        $poster->ensureCustomerLiabilityAccount($wallet);

        $this->actingAs($admin, 'web')
            ->post("/customers/{$customer->id}/wallet/adjust", [
                'direction' => 'credit',
                'amount' => 500,
                'note' => 'Billing adjustment',
            ])
            ->assertSessionHas('success', 'customers.wallet_adjust.success');

        $this->assertSame(1500, (int) $wallet->fresh()->balance);
    }

    public function test_billing_adjust_balance_permission_can_adjust_customer_wallet(): void
    {
        RolePermissionSeeder::sync();
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(AppPermissions::BillingAdjustBalance);

        $customer = User::factory()->create();
        $wallet = Wallet::factory()->create(['user_id' => $customer->id, 'balance' => 1000]);
        $poster = app(LedgerPoster::class);
        $poster->ensureSystemAccounts();
        $poster->ensureCustomerLiabilityAccount($wallet);

        $this->actingAs($admin, 'web')
            ->post("/customers/{$customer->id}/wallet/adjust", [
                'direction' => 'credit',
                'amount' => 500,
                'note' => 'Billing history adjustment',
            ])
            ->assertSessionHas('success', 'customers.wallet_adjust.success');

        $this->assertSame(1500, (int) $wallet->fresh()->balance);
    }

    public function test_customer_update_and_billing_update_permissions_do_not_allow_wallet_adjustment(): void
    {
        RolePermissionSeeder::sync();
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['customers.update', 'billing.update']);
        $customer = User::factory()->create();
        $wallet = Wallet::factory()->create(['user_id' => $customer->id, 'balance' => 1000]);

        $this->actingAs($admin, 'web')
            ->post("/customers/{$customer->id}/wallet/adjust", [
                'direction' => 'credit',
                'amount' => 500,
                'note' => 'Unauthorized adjustment',
            ])
            ->assertForbidden();

        $this->assertSame(1000, (int) $wallet->fresh()->balance);
        $this->assertDatabaseCount('ledger_transactions', 0);
    }

    public function test_admin_can_debit_with_related_transaction(): void
    {
        $admin = $this->adminWithWalletAdjustmentPermission();
        $customer = User::factory()->create();
        $wallet = Wallet::factory()->create(['user_id' => $customer->id, 'balance' => 0]);
        $poster = app(LedgerPoster::class);
        $poster->ensureSystemAccounts();
        $poster->ensureCustomerLiabilityAccount($wallet);

        $source = $poster->creditWallet(
            wallet: $wallet->fresh(),
            amount: 2000,
            contraAccount: LedgerAccountCode::CashTopup,
            type: LedgerTransactionType::Topup,
            status: LedgerTransactionStatus::Completed,
            idempotencyKey: 'source-topup',
        );

        $this->actingAs($admin, 'web')
            ->post("/customers/{$customer->id}/wallet/adjust", [
                'direction' => 'debit',
                'amount' => 300,
                'note' => 'Correct over-credit on top-up',
                'related_transaction_id' => $source->id,
            ])
            ->assertRedirect();

        $this->assertSame(1700, (int) $wallet->fresh()->balance);

        $adjustment = LedgerTransaction::query()
            ->where('type', LedgerTransactionType::Adjustment)
            ->latest('id')
            ->first();

        $this->assertNotNull($adjustment);
        $this->assertSame($source->id, $adjustment->related_transaction_id);
        $this->assertSame('Correct over-credit on top-up', $adjustment->note);
    }

    public function test_related_transaction_must_belong_to_customer(): void
    {
        $admin = $this->adminWithWalletAdjustmentPermission();
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $wallet = Wallet::factory()->create(['user_id' => $customer->id, 'balance' => 1000]);
        $otherWallet = Wallet::factory()->create(['user_id' => $other->id, 'balance' => 0]);
        $poster = app(LedgerPoster::class);
        $poster->ensureSystemAccounts();
        $poster->ensureCustomerLiabilityAccount($wallet);
        $poster->ensureCustomerLiabilityAccount($otherWallet);

        $foreign = $poster->creditWallet(
            wallet: $otherWallet->fresh(),
            amount: 100,
            contraAccount: LedgerAccountCode::CashTopup,
            type: LedgerTransactionType::Topup,
            status: LedgerTransactionStatus::Completed,
            idempotencyKey: 'foreign-topup',
        );

        $this->actingAs($admin, 'web')
            ->from("/customers/{$customer->id}")
            ->post("/customers/{$customer->id}/wallet/adjust", [
                'direction' => 'credit',
                'amount' => 50,
                'note' => 'Bad link',
                'related_transaction_id' => $foreign->id,
            ])
            ->assertRedirect("/customers/{$customer->id}")
            ->assertSessionHasErrors('related_transaction_id');

        $this->assertSame(1000, (int) $wallet->fresh()->balance);
    }

    public function test_debit_cannot_exceed_balance(): void
    {
        $admin = $this->adminWithWalletAdjustmentPermission();
        $customer = User::factory()->create();
        $wallet = Wallet::factory()->create(['user_id' => $customer->id, 'balance' => 100]);
        $poster = app(LedgerPoster::class);
        $poster->ensureSystemAccounts();
        $poster->ensureCustomerLiabilityAccount($wallet);

        $this->actingAs($admin, 'web')
            ->from("/customers/{$customer->id}")
            ->post("/customers/{$customer->id}/wallet/adjust", [
                'direction' => 'debit',
                'amount' => 500,
                'note' => 'Too much',
            ])
            ->assertRedirect("/customers/{$customer->id}")
            ->assertSessionHasErrors('amount');

        $this->assertSame(100, (int) $wallet->fresh()->balance);
    }

    private function adminWithWalletAdjustmentPermission(): Admin
    {
        RolePermissionSeeder::sync();
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(AppPermissions::CustomerAdjustBalance);
        $this->assertTrue($admin->can(AppPermissions::CustomerAdjustBalance));

        return $admin;
    }
}
