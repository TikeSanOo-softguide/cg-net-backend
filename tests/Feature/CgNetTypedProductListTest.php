<?php

namespace Tests\Feature;

use App\Models\CgNetProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CgNetTypedProductListTest extends TestCase
{
    use RefreshDatabase;

    public function test_typed_product_endpoints_fetch_the_matching_provider_catalog_and_merge_customizations(): void
    {
        config([
            'services.cg_api.url' => 'https://provider.test/WalletApp/ServerCommand',
            'services.cg_api.client_id' => 'provider-client',
            'services.cg_api.client_secret' => 'provider-secret',
        ]);

        CgNetProduct::query()->create($this->customization('FTTH', 'ftth-100', 0, true, false));
        CgNetProduct::query()->create($this->customization('FTTH', 'ftth-101', 1, true));
        CgNetProduct::query()->create($this->customization('FTTH', 'ftth-102', 0, false));
        CgNetProduct::query()->create($this->customization('FTTH', 'ftth-104', 0, true));
        CgNetProduct::query()->create($this->customization('FTTH', 'ftth-105', 0, true));
        CgNetProduct::query()->create($this->customization('CG', 'cg-200', 2, true));
        CgNetProduct::query()->create($this->customization('CG Router', 'cg-201', 3, true));
        CgNetProduct::query()->create($this->customization('CG_NET', 'cg-net-300', 3, true));

        Http::fake([
            'provider.test/WalletApp/ServerCommand/GetTokenAPI*' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'token' => 'provider-access-token',
            ]),
            'provider.test/WalletApp/ServerCommand/FTTHProductInfoListAPI' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'result' => [
                    $this->providerProduct('ftth-100'),
                    $this->providerProduct('ftth-101'),
                    $this->providerProduct('ftth-102'),
                    $this->providerProduct('ftth-103'),
                    $this->providerProduct('ftth-104'),
                    $this->providerProduct('ftth-105'),
                ],
            ]),
            'provider.test/WalletApp/ServerCommand/CGRouterProductInfoListAPI' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'result' => [$this->providerProduct('cg-200'), $this->providerProduct('cg-201')],
            ]),
            'provider.test/WalletApp/ServerCommand/CGNETProductInfoListAPI' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'result' => [$this->providerProduct('cg-net-300')],
            ]),
        ]);

        $this->getJson('/api/web-app/products/ftth')
            ->assertOk()
            ->assertJsonPath('ErrCode', 0)
            ->assertJsonPath('result.0.productID', 'ftth-104')
            ->assertJsonMissingPath('result.0.serviceType')
            ->assertJsonPath('result.1.productID', 'ftth-105')
            ->assertJsonPath('result.2.productID', 'ftth-100')
            ->assertJsonPath('result.3.productID', 'ftth-101')
            ->assertJsonPath('result.3.productNameEn', 'Custom ftth-101')
            ->assertJsonPath('result.3.productNameMy', 'မြန်မာ ftth-101')
            ->assertJsonPath('result.3.productNameZh', '自定义 ftth-101')
            ->assertJsonPath('result.3.productLineEn', 'Fiber')
            ->assertJsonPath('result.3.productLineMy', 'ဖိုင်ဘာ')
            ->assertJsonPath('result.3.productLineZh', '光纤')
            ->assertJsonPath('result.3.displayColor', '#123456')
            ->assertJsonPath('result.3.isSpecial', true)
            ->assertJsonFragment([
                'productID' => 'ftth-103',
                'productNameEn' => 'Provider ftth-103',
                'productNameMy' => 'Provider ftth-103',
                'productNameZh' => 'Provider ftth-103',
                'productLineEn' => 'FTTH',
                'productLineMy' => 'FTTH',
                'productLineZh' => 'FTTH',
            ])
            ->assertJsonMissing(['productID' => 'ftth-102']);

        $this->getJson('/api/web-app/products/cg')
            ->assertOk()
            ->assertJsonPath('result.0.productID', 'cg-200')
            ->assertJsonPath('result.0.productNameEn', 'Custom cg-200')
            ->assertJsonPath('result.1.productID', 'cg-201')
            ->assertJsonPath('result.1.productNameEn', 'Custom cg-201')
            ->assertJsonMissingPath('result.0.serviceType');

        $this->getJson('/api/web-app/products/cg-net')
            ->assertOk()
            ->assertJsonPath('result.0.productID', 'cg-net-300')
            ->assertJsonMissingPath('result.0.serviceType');

        Http::assertSent(fn($request): bool => str_ends_with($request->url(), '/FTTHProductInfoListAPI'));
        Http::assertSent(fn($request): bool => str_ends_with($request->url(), '/CGRouterProductInfoListAPI'));
        Http::assertSent(fn($request): bool => str_ends_with($request->url(), '/CGNETProductInfoListAPI'));
    }

    /**
     * @return array<string, mixed>
     */
    private function customization(
        string $type,
        string $productId,
        int $sortOrder,
        bool $isActive,
        bool $isSpecial = true,
    ): array {
        return [
            'type' => $type,
            'product_id' => $productId,
            'product_name' => "Provider {$productId}",
            'product_name_en' => "Custom {$productId}",
            'product_name_my' => "မြန်မာ {$productId}",
            'product_name_zh' => "自定义 {$productId}",
            'product_line_en' => $productId === 'ftth-101' ? 'Fiber' : null,
            'product_line_my' => $productId === 'ftth-101' ? 'ဖိုင်ဘာ' : null,
            'product_line_zh' => $productId === 'ftth-101' ? '光纤' : null,
            'product_price' => 100,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => $type,
            'product_speed' => '10M',
            'display_color' => '#123456',
            'is_active' => $isActive,
            'is_special' => $isSpecial,
            'is_available' => true,
            'sort_order' => $sortOrder,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function providerProduct(string $productId): array
    {
        return [
            'productID' => $productId,
            'productName' => "Provider {$productId}",
            'productPrice' => 100,
            'monthCycle' => 1,
            'monthCycleUnit' => '月',
            'productLine' => 'FTTH',
            'productSpeed' => '10M',
            'totalData' => null,
            'installationFee' => null,
        ];
    }
}
