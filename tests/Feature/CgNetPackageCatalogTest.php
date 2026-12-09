<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\CgNetProduct;
use App\Services\Package\CgNetPackageCatalogSync;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CgNetPackageCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_refreshes_provider_fields_without_overwriting_custom_settings(): void
    {
        $this->configureProvider();

        $configured = CgNetProduct::query()->create([
            ...$this->productAttributes('CG_NET', '236', 'Old name', 79),
            'product_name_en' => 'CG Home',
            'product_name_my' => 'CG အိမ်',
            'product_name_zh' => 'CG 家庭',
            'display_color' => '#FF8800',
            'is_active' => false,
            'is_special' => true,
            'sort_order' => 8,
        ]);
        $stale = CgNetProduct::query()->create([...$this->productAttributes('FTTH', 'old-ftth', 'Old FTTH', 200)]);

        Http::fake([
            'provider.test/WalletApp/ServerCommand/GetTokenAPI*' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'token' => 'provider-access-token',
            ]),
            'provider.test/WalletApp/ServerCommand/CGNETProductInfoListAPI' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'result' => [$this->providerProduct('236', 'CG-NET 99', 99)],
            ]),
            'provider.test/WalletApp/ServerCommand/FTTHProductInfoListAPI' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'result' => [$this->providerProduct('249', 'FTTH 500', 500)],
            ]),
            'provider.test/WalletApp/ServerCommand/CGRouterProductInfoListAPI' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'result' => [$this->providerProduct('310', 'Router 1500', 1500)],
            ]),
        ]);

        app(CgNetPackageCatalogSync::class)->sync();

        $configured->refresh();
        $stale->refresh();
        $this->assertSame('CG-NET 99', $configured->product_name);
        $this->assertSame('99.00', $configured->product_price);
        $this->assertSame('#FF8800', $configured->display_color);
        $this->assertSame('CG Home', $configured->product_name_en);
        $this->assertSame('CG အိမ်', $configured->product_name_my);
        $this->assertSame('CG 家庭', $configured->product_name_zh);
        $this->assertFalse($configured->is_active);
        $this->assertTrue($configured->is_special);
        $this->assertSame(8, $configured->sort_order);
        $this->assertTrue($configured->is_available);
        $this->assertFalse($stale->is_available);

        $this->assertDatabaseHas('cg_net_products', [
            'type' => 'FTTH',
            'product_id' => '249',
            'is_available' => true,
        ]);
        $this->assertDatabaseHas('cg_net_products', [
            'type' => 'CG',
            'product_id' => '310',
            'is_available' => true,
        ]);
    }

    public function test_admin_can_save_visibility_order_color_and_special_flag(): void
    {
        RolePermissionSeeder::sync();
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $product = CgNetProduct::query()->create([...$this->productAttributes('CG_NET', '236', 'CG-NET 79', 79)]);

        $this->actingAs($admin, 'web')
            ->get('/packages/cg-net-products?search=236&type=CG_NET&line=Fiber')
            ->assertOk()
            ->assertInertia(
                fn($page) => $page
                    ->component('Package/CgNetCatalog')
                    ->has('products', 1)
                    ->where('products.0.product_id', '236')
                    ->where('filters.search', '236')
                    ->where('filters.type', 'CG_NET')
                    ->where('filters.line', 'Fiber'),
            );

        $this->actingAs($admin, 'web')
            ->put('/packages/cg-net-products/' . $product->id, [
                'is_active' => false,
                'is_special' => true,
                'product_name_en' => 'Home 79',
                'product_name_my' => 'အိမ် ၇၉',
                'product_name_zh' => '家庭 79',
                'sort_order' => 4,
                'display_color' => '#123456',
            ])
            ->assertRedirect();

        $product->refresh();
        $this->assertFalse($product->is_active);
        $this->assertTrue($product->is_special);
        $this->assertSame('Home 79', $product->product_name_en);
        $this->assertSame('အိမ် ၇၉', $product->product_name_my);
        $this->assertSame('家庭 79', $product->product_name_zh);
        $this->assertSame(4, $product->sort_order);
        $this->assertSame('#123456', $product->display_color);
    }

    public function test_failed_provider_sync_does_not_change_saved_catalog(): void
    {
        $this->configureProvider();
        $product = CgNetProduct::query()->create([...$this->productAttributes('CG_NET', '236', 'Existing', 79)]);

        Http::fake([
            'provider.test/WalletApp/ServerCommand/GetTokenAPI*' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'token' => 'provider-access-token',
            ]),
            'provider.test/WalletApp/ServerCommand/CGNETProductInfoListAPI' => Http::response([
                'ErrCode' => 1,
                'Message' => 'unavailable',
                'result' => [],
            ]),
        ]);

        try {
            app(CgNetPackageCatalogSync::class)->sync();
            $this->fail('Expected provider sync to fail.');
        } catch (\RuntimeException) {
            $this->assertSame('Existing', $product->fresh()->product_name);
            $this->assertTrue($product->fresh()->is_available);
        }
    }

    private function configureProvider(): void
    {
        config([
            'services.cg_api.url' => 'https://provider.test/WalletApp/ServerCommand',
            'services.cg_api.client_id' => 'provider-client',
            'services.cg_api.client_secret' => 'provider-secret',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function productAttributes(string $type, string $id, string $name, int $price): array
    {
        return [
            'type' => $type,
            'product_id' => $id,
            'product_name' => $name,
            'product_price' => $price,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'CG-NET',
            'product_speed' => '10M',
            'installation_fee' => null,
            'is_active' => true,
            'is_special' => false,
            'is_available' => true,
            'sort_order' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function providerProduct(string $id, string $name, float $price): array
    {
        return [
            'productID' => $id,
            'productName' => $name,
            'productPrice' => $price,
            'monthCycle' => 1,
            'monthCycleUnit' => '月',
            'productLine' => 'CG-NET',
            'productSpeed' => '10M',
            'totalData' => null,
            'installationFee' => null,
        ];
    }
}
