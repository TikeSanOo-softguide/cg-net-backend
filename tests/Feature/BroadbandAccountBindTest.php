<?php

namespace Tests\Feature;

use App\Models\CgNetProduct;
use App\Models\User;
use App\Services\BroarbandAccount\AccountInfoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BroadbandAccountBindTest extends TestCase
{
    use RefreshDatabase;

    public function test_check_account_returns_provider_account_details_for_submitted_account(): void
    {
        $user = User::factory()->create([
            'service_type' => null,
            'broadband_account_number' => null,
        ]);
        $account = [
            'account' => '12345678',
            'status' => 'active',
            'customer_name' => 'Test Customer',
            'productID' => 'cg-product-1',
            'productName' => 'Provider package',
            'productLine' => 'CG',
            'productPrice' => 1000,
            'productSpeed' => '20Mbps',
            'monthCycle' => 1,
        ];
        CgNetProduct::query()->create([
            'type' => 'CG',
            'product_id' => 'cg-product-1',
            'product_name' => 'Provider package',
            'product_name_en' => 'Customized package',
            'product_name_my' => 'Customized package MY',
            'product_name_zh' => '自定义套餐',
            'product_price' => 1000,
            'month_cycle' => 1,
            'month_cycle_unit' => 'month',
            'product_line' => 'CG',
            'product_line_en' => 'Customized line',
            'product_line_my' => 'Customized line MY',
            'product_line_zh' => '自定义线路',
            'product_speed' => '20Mbps',
            'display_color' => '#123456',
            'is_special' => true,
            'sort_order' => 1,
            'is_active' => false,
            'is_available' => true,
        ]);

        $accountInfoService = $this->mock(AccountInfoService::class);
        $accountInfoService
            ->shouldReceive('find')
            ->once()
            ->with('CG', '12345678')
            ->andReturn($account);
        $accountInfoService
            ->shouldReceive('storedServiceType')
            ->once()
            ->with('CG')
            ->andReturn('CG Router');

        $this->withToken($user->createToken('check')->plainTextToken)
            ->postJson('/api/broadband-account/check-account', [
                'account_number' => '12345678',
                'service_type' => 'CG',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.account', $account['account'])
            ->assertJsonPath('data.productName', $account['productName'])
            ->assertJsonPath('data.productNameEn', 'Customized package')
            ->assertJsonPath('data.productLineEn', 'Customized line')
            ->assertJsonMissingPath('data.product_name_en')
            ->assertJsonMissingPath('data.displayColor')
            ->assertJsonMissingPath('data.isSpecial')
            ->assertJsonMissingPath('data.sortOrder');
    }

    public function test_check_account_rejects_an_account_not_found_by_the_provider(): void
    {
        $user = User::factory()->create();

        $this->mock(AccountInfoService::class)
            ->shouldReceive('find')
            ->once()
            ->with('FTTH', '87654321')
            ->andReturnNull();

        $this->withToken($user->createToken('check')->plainTextToken)
            ->postJson('/api/broadband-account/check-account', [
                'account_number' => '87654321',
                'service_type' => 'FTTH',
            ])
            ->assertNotFound()
            ->assertJsonPath('code', 'MSG-BB-002')
            ->assertJsonPath('success', false);
    }

    public function test_check_account_rejects_an_account_already_bound_to_another_user(): void
    {
        $user = User::factory()->create();
        User::factory()->create([
            'service_type' => 'CG Router',
            'broadband_account_number' => '12345678',
        ]);

        $accountInfoService = $this->mock(AccountInfoService::class);
        $accountInfoService
            ->shouldReceive('find')
            ->once()
            ->with('CG', '12345678')
            ->andReturn(['account' => '12345678', 'status' => 'active']);
        $accountInfoService
            ->shouldReceive('storedServiceType')
            ->once()
            ->with('CG')
            ->andReturn('CG Router');

        $this->withToken($user->createToken('check')->plainTextToken)
            ->postJson('/api/broadband-account/check-account', [
                'account_number' => '12345678',
                'service_type' => 'CG',
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'MSG-BB-010')
            ->assertJsonPath('success', false);
    }

    public function test_bind_rejects_a_service_type_other_than_ftth_or_cg(): void
    {
        $user = User::factory()->create(['broadband_account_number' => null]);

        $this->withToken($user->createToken('bind')->plainTextToken)
            ->postJson('/api/broadband-account/bind', [
                'account_number' => '12345678',
                'service_type' => 'OTHER',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('service_type');

        $this->assertNull($user->fresh()->broadband_account_number);
    }

    public function test_bind_rejects_an_account_number_already_used_by_another_user(): void
    {
        $user = User::factory()->create();
        User::factory()->create([
            'service_type' => 'CG',
            'broadband_account_number' => '12345678',
        ]);
        $accountInfoService = $this->mock(AccountInfoService::class);
        $accountInfoService
            ->shouldReceive('find')
            ->once()
            ->with('CG', '12345678')
            ->andReturn(['account' => '12345678', 'status' => 'active']);
        $accountInfoService
            ->shouldReceive('storedServiceType')
            ->once()
            ->with('CG')
            ->andReturn('CG Router');

        $this->withToken($user->createToken('bind')->plainTextToken)
            ->postJson('/api/broadband-account/bind', [
                'account_number' => '12345678',
                'service_type' => 'CG',
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'MSG-BB-010')
            ->assertJsonPath('message', 'broadband_account_already_bound');

        $this->assertNull($user->fresh()->broadband_account_number);
        $this->assertNull($user->fresh()->service_type);
    }

    public function test_bind_stores_service_type_and_unbinds_the_matching_account(): void
    {
        config([
            'services.cg_api.url' => 'https://provider.test/WalletApp/ServerCommand',
            'services.cg_api.client_id' => 'customer-client',
            'services.cg_api.client_secret' => 'customer-secret',
        ]);
        Http::fake([
            'provider.test/WalletApp/ServerCommand/GetTokenAPI*' => Http::response([
                'ErrCode' => 0,
                'token' => 'customer-test-token',
                'expires_in' => 3600,
            ]),
            'provider.test/WalletApp/ServerCommand/AccountInfoAPI*' => Http::response([
                'ErrCode' => 0,
                'Data' => ['account' => '12345678', 'status' => 'active'],
            ]),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('bind')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/broadband-account/bind', [
                'account_number' => '12345678',
                'service_type' => 'CG',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('12345678', $user->fresh()->broadband_account_number);
        $this->assertSame('CG Router', $user->fresh()->service_type);

        $this->withToken($token)
            ->postJson('/api/broadband-account/unbind', ['account_number' => '12345678'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertNull($user->fresh()->broadband_account_number);
        $this->assertNull($user->fresh()->service_type);
    }

    public function test_unbind_accepts_an_unprefixed_account_for_a_prefixed_binding(): void
    {
        $user = User::factory()->create([
            'service_type' => 'CG',
            'broadband_account_number' => 'CG12345678',
        ]);

        $this->withToken($user->createToken('unbind')->plainTextToken)
            ->postJson('/api/broadband-account/unbind', [
                'account_number' => '12345678',
                'service_type' => 'CG',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertNull($user->fresh()->broadband_account_number);
        $this->assertNull($user->fresh()->service_type);
    }

    public function test_unbind_rejects_an_account_that_does_not_match_the_current_binding(): void
    {
        $user = User::factory()->create([
            'service_type' => 'CG',
            'broadband_account_number' => '12345678',
        ]);

        $this->withToken($user->createToken('unbind')->plainTextToken)
            ->postJson('/api/broadband-account/unbind', ['account_number' => '87654321'])
            ->assertNotFound();

        $this->assertSame('12345678', $user->fresh()->broadband_account_number);
        $this->assertSame('CG', $user->fresh()->service_type);
    }
}
