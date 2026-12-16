<?php

namespace Tests\Feature;

use App\Models\CgNetProduct;
use App\Models\User;
use App\Services\BroarbandAccount\AccountInfoService;
use App\Services\BroarbandAccount\BroadbandApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternetBillCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_check_returns_account_product_and_outstanding_bill(): void
    {
        CgNetProduct::query()->create([
            'type' => 'FTTH',
            'product_id' => '218',
            'product_name' => '10M_1个月',
            'product_name_en' => 'Customized 10M',
            'product_name_my' => 'စိတ်ကြိုက် 10M',
            'product_name_zh' => '自定义 10M',
            'product_price' => 128,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'FTTH Home',
            'product_line_en' => 'Customized FTTH',
            'product_line_my' => 'စိတ်ကြိုက် FTTH',
            'product_line_zh' => '自定义 FTTH',
            'product_speed' => '10M',
            'display_color' => '#123456',
            'is_active' => false,
            'is_available' => true,
        ]);

        $this->mock(AccountInfoService::class)
            ->shouldReceive('find')
            ->once()
            ->with('FTTH', 'FTTH123456789')
            ->andReturn([
                'account' => 'FTTH123456789',
                'productID' => '218',
                'productName' => '10M_1个月',
                'productLine' => 'FTTH Home',
                'productPrice' => 128,
                'productSpeed' => '10M',
                'endtime' => '2026-12-31 23:59:59',
                'name' => 'Maung',
                'mobile' => '09123456789',
                'address' => 'Yangon',
            ]);

        $user = User::factory()->create();

        $this->withToken($user->createToken('pay-bill')->plainTextToken)
            ->postJson('/api/internet-bills/check', [
                'account_number' => 'FTTH123456789',
                'service_type' => 'FTTH',
            ])
            ->assertOk()
            ->assertJsonPath('code', 'MSG-FTTH-014')
            ->assertJsonPath('data.account', 'FTTH123456789')
            ->assertJsonPath('data.service_type', 'FTTH')
            ->assertJsonPath('data.product_id', '218')
            ->assertJsonPath('data.product_line', 'FTTH Home')
            ->assertJsonPath('data.product_speed', '10M')
            ->assertJsonPath('data.product_name_en', 'Customized 10M')
            ->assertJsonPath('data.product_name_my', 'စိတ်ကြိုက် 10M')
            ->assertJsonPath('data.product_name_zh', '自定义 10M')
            ->assertJsonPath('data.product_line_en', 'Customized FTTH')
            ->assertJsonPath('data.product_line_my', 'စိတ်ကြိုက် FTTH')
            ->assertJsonPath('data.product_line_zh', '自定义 FTTH')
            ->assertJsonMissingPath('data.display_color')
            ->assertJsonMissingPath('data.is_special')
            ->assertJsonMissingPath('data.sort_order')
            ->assertJsonMissingPath('data.productNameEn')
            ->assertJsonPath('data.duration', '1个月')
            ->assertJsonPath('data.end_time', '2026-12-31 23:59:59')
            ->assertJsonPath('data.product_price', 128)
            ->assertJsonPath('data.outstanding_amount', 128)
            ->assertJsonPath('data.customer_name', 'Maung')
            ->assertJsonPath('data.phone', '09123456789')
            ->assertJsonPath('data.address', 'Yangon')
            ->assertJsonPath('data.month_cycle', 1)
            ->assertJsonPath('data.month_cycle_unit', '月')
            ->assertJsonMissingPath('data.terms');
    }

    public function test_check_accepts_a_linked_cg_router_account(): void
    {
        $this->mock(AccountInfoService::class)
            ->shouldReceive('find')
            ->once()
            ->with('CG', 'CG123456')
            ->andReturn([
                'account' => 'CG123456',
                'productID' => '88',
                'productName' => 'CG 20M',
                'productLine' => 'CG Router',
                'productPrice' => 200,
                'productSpeed' => '20M',
                'endtime' => '2026-12-31 23:59:59',
                'name' => 'Aye',
                'mobile' => '09987654321',
                'address' => 'Mandalay',
            ]);

        $user = User::factory()->create();

        $this->withToken($user->createToken('pay-bill')->plainTextToken)
            ->postJson('/api/internet-bills/check', [
                'account_number' => 'CG123456',
                'service_type' => 'CG Router',
            ])
            ->assertOk()
            ->assertJsonPath('data.service_type', 'CG')
            ->assertJsonPath('data.account', 'CG123456')
            ->assertJsonPath('data.product_line', 'CG Router');
    }

    public function test_check_returns_not_found_when_the_account_does_not_match(): void
    {
        $this->mock(AccountInfoService::class)
            ->shouldReceive('find')
            ->once()
            ->andReturn(null);

        $user = User::factory()->create();

        $this->withToken($user->createToken('pay-bill')->plainTextToken)
            ->postJson('/api/internet-bills/check', [
                'account_number' => 'FTTH000',
                'service_type' => 'CG',
            ])
            ->assertNotFound()
            ->assertJsonPath('code', 'MSG-FTTH-004');
    }

    public function test_check_returns_not_found_when_the_provider_rejects_the_lookup(): void
    {
        $this->mock(AccountInfoService::class)
            ->shouldReceive('find')
            ->once()
            ->andThrow(new BroadbandApiException('broadband_api_account_request_rejected', 'rejected'));

        $user = User::factory()->create();

        $this->withToken($user->createToken('pay-bill')->plainTextToken)
            ->postJson('/api/internet-bills/check', [
                'account_number' => 'FTTH000',
                'service_type' => 'FTTH',
            ])
            ->assertNotFound()
            ->assertJsonPath('code', 'MSG-FTTH-004');
    }
}
