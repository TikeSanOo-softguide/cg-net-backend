<?php

namespace Tests\Feature;

use App\Models\CgNetProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CgNetProductListTest extends TestCase
{
    use RefreshDatabase;

    public function test_cg_net_products_come_from_the_provider_product_list(): void
    {
        config([
            'services.cg_api.url' => 'https://provider.test/WalletApp/ServerCommand',
            'services.cg_api.client_id' => 'provider-client',
            'services.cg_api.client_secret' => 'provider-secret',
        ]);
        CgNetProduct::query()->create([
            'type' => 'CG_NET',
            'product_id' => '236',
            'product_name' => 'CG-NET-79元_无限网卡_月',
            'product_name_en' => 'Customized CG-NET 79',
            'product_name_my' => 'စိတ်ကြိုက် CG-NET 79',
            'product_name_zh' => '自定义 CG-NET 79',
            'product_price' => 79,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'CG-NET',
            'product_line_en' => 'Customized CG-NET',
            'product_line_my' => 'စိတ်ကြိုက် CG-NET',
            'product_line_zh' => '自定义 CG-NET',
            'product_speed' => '10M',
            'display_color' => '#123456',
            'is_active' => true,
            'is_special' => true,
            'is_available' => true,
            'sort_order' => 1,
        ]);
        Http::fake([
            'provider.test/WalletApp/ServerCommand/GetTokenAPI*' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'token' => 'provider-access-token',
            ]),
            'provider.test/WalletApp/ServerCommand/CGNETProductInfoListAPI' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'result' => [
                    [
                        'productID' => '236',
                        'productName' => 'CG-NET-79元_无限网卡_月',
                        'productPrice' => 79.0,
                        'monthCycle' => 1,
                        'monthCycleUnit' => '月',
                        'productLine' => 'CG-NET',
                        'productSpeed' => '10M',
                        'installationFee' => null,
                    ],
                ],
            ]),
        ]);

        $this->getJson('/api/web-app/cg-net-products')
            ->assertOk()
            ->assertJsonPath('ErrCode', 0)
            ->assertJsonPath('Message', 'ok')
            ->assertJsonPath('result.0.productID', '236')
            ->assertJsonMissingPath('result.0.serviceType')
            ->assertJsonPath('result.0.productName', 'CG-NET-79元_无限网卡_月')
            ->assertJsonPath('result.0.productPrice', 79)
            ->assertJsonPath('result.0.monthCycle', 1)
            ->assertJsonPath('result.0.monthCycleUnit', '月')
            ->assertJsonPath('result.0.productLine', 'CG-NET')
            ->assertJsonPath('result.0.productNameEn', 'Customized CG-NET 79')
            ->assertJsonPath('result.0.productLineEn', 'Customized CG-NET')
            ->assertJsonPath('result.0.productSpeed', '10M')
            ->assertJsonPath('result.0.displayColor', '#123456')
            ->assertJsonPath('result.0.isSpecial', true)
            ->assertJsonPath('result.0.sortOrder', 1)
            ->assertJsonPath('result.0.installationFee', null);

        Http::assertSent(
            fn($request): bool => $request->url() ===
                'https://provider.test/WalletApp/ServerCommand/CGNETProductInfoListAPI',
        );
    }

    public function test_cg_net_products_returns_message_code_when_catalog_unavailable(): void
    {
        config([
            'services.cg_api.url' => 'https://provider.test/WalletApp/ServerCommand',
            'services.cg_api.client_id' => 'provider-client',
            'services.cg_api.client_secret' => 'provider-secret',
        ]);
        Http::fake([
            'provider.test/WalletApp/ServerCommand/GetTokenAPI*' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'token' => 'provider-access-token',
            ]),
            'provider.test/WalletApp/ServerCommand/CGNETProductInfoListAPI' => Http::response([
                'ErrCode' => 100,
                'Message' => 'provider boom',
                'result' => [],
            ]),
        ]);

        $this->getJson('/api/web-app/cg-net-products')
            ->assertStatus(503)
            ->assertJsonPath('code', 'MSG-PKG-003')
            ->assertJsonMissing(['message' => 'provider boom']);
    }
}
