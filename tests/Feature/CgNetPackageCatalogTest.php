<?php

namespace Tests\Feature;

use App\Enums\ActivityLogEvent;
use App\Enums\ActivityLogName;
use App\Models\Admin;
use App\Models\CgNetProduct;
use App\Services\Package\CgNetPackageCatalogSync;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Activitylog\Models\Activity;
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
            'product_line_en' => 'Fiber',
            'product_line_my' => 'ဖိုင်ဘာ',
            'product_line_zh' => '光纤',
            'display_color' => '#FF8800',
            'is_active' => false,
            'is_special' => true,
            'sort_order' => 8,
        ]);
        $stale = CgNetProduct::query()->create([...$this->productAttributes('FTTH', 'old-ftth', 'Old FTTH', 200)]);
        $withoutCustomValues = CgNetProduct::query()->create([
            ...$this->productAttributes('FTTH', '249', 'Old FTTH name', 250),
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
        $withoutCustomValues->refresh();
        $this->assertSame('CG-NET 99', $configured->product_name);
        $this->assertSame('99.00', $configured->product_price);
        $this->assertSame('#FF8800', $configured->display_color);
        $this->assertSame('Fiber', $configured->product_line_en);
        $this->assertSame('ဖိုင်ဘာ', $configured->product_line_my);
        $this->assertSame('光纤', $configured->product_line_zh);
        $this->assertSame('CG Home', $configured->product_name_en);
        $this->assertSame('CG အိမ်', $configured->product_name_my);
        $this->assertSame('CG 家庭', $configured->product_name_zh);
        $this->assertFalse($configured->is_active);
        $this->assertTrue($configured->is_special);
        $this->assertSame(8, $configured->sort_order);
        $this->assertTrue($configured->is_available);
        $this->assertFalse($stale->is_available);
        $this->assertSame('FTTH 500', $withoutCustomValues->product_name_en);
        $this->assertSame('FTTH 500', $withoutCustomValues->product_name_my);
        $this->assertSame('FTTH 500', $withoutCustomValues->product_name_zh);
        $this->assertSame('CG-NET', $withoutCustomValues->product_line_en);
        $this->assertSame('CG-NET', $withoutCustomValues->product_line_my);
        $this->assertSame('CG-NET', $withoutCustomValues->product_line_zh);
        $this->assertSame('#0100ca', $withoutCustomValues->display_color);

        $this->assertDatabaseHas('cg_net_products', [
            'type' => 'FTTH',
            'product_id' => '249',
            'is_available' => true,
        ]);
        $this->assertDatabaseHas('cg_net_products', [
            'type' => 'CG',
            'product_id' => '310',
            'product_name_en' => 'Router 1500',
            'product_name_my' => 'Router 1500',
            'product_name_zh' => 'Router 1500',
            'product_line_en' => 'CG-NET',
            'product_line_my' => 'CG-NET',
            'product_line_zh' => 'CG-NET',
            'display_color' => '#0100ca',
            'is_available' => true,
        ]);
    }

    public function test_admin_can_save_product_name_line_and_display_settings(): void
    {
        RolePermissionSeeder::sync();
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $product = CgNetProduct::query()->create([...$this->productAttributes('CG_NET', '236', 'CG-NET 79', 79)]);
        $sameLineProduct = CgNetProduct::query()->create([
            ...$this->productAttributes('FTTH', 'ftth-100', 'FTTH 100', 100),
        ]);
        $otherLineProduct = CgNetProduct::query()->create([
            ...$this->productAttributes('FTTH', 'ftth-200', 'FTTH 200', 200),
            'product_line' => 'Other line',
        ]);

        $this->actingAs($admin, 'web')
            ->get('/packages/cg-net-products?search=236&type=CG_NET&line=CG-NET&visibility=hidden&special=special')
            ->assertOk()
            ->assertInertia(
                fn($page) => $page
                    ->component('Package/CgNetCatalog')
                    ->has('products', 3)
                    ->where('products.2.product_id', '236')
                    ->where('filters.search', '236')
                    ->where('filters.type', 'CG_NET')
                    ->where('filters.line', 'CG-NET')
                    ->where('filters.visibility', 'hidden')
                    ->where('filters.special', 'special'),
            );

        $this->actingAs($admin, 'web')
            ->put('/packages/cg-net-products/line', [
                'line' => 'CG-NET',
                'product_line_en' => '  Fiber  ',
                'product_line_zh' => '  光纤  ',
            ])
            ->assertRedirect();

        $this->actingAs($admin, 'web')
            ->put('/packages/cg-net-products/' . $product->id, [
                'is_active' => false,
                'is_special' => true,
                'product_name_en' => '  Home 79  ',
                'product_name_my' => 'အိမ် ၇၉',
                'product_name_zh' => '家庭 79',
                'product_line_en' => 'Should not be updated here',
                'sort_order' => 4,
                'display_color' => '#123456',
            ])
            ->assertRedirect();

        $this->assertSame('Fiber', $product->fresh()->product_line_en);

        $this->actingAs($admin, 'web')
            ->put('/packages/cg-net-products/line', [
                'line' => 'CG-NET',
                'product_line_en' => '  Fiber  ',
                'product_line_my' => '  ဖိုင်ဘာ  ',
                'product_line_zh' => '  光纤  ',
            ])
            ->assertRedirect();

        $product->refresh();
        $sameLineProduct->refresh();
        $otherLineProduct->refresh();
        $this->assertFalse($product->is_active);
        $this->assertTrue($product->is_special);
        $this->assertSame('Home 79', $product->product_name_en);
        $this->assertSame('အိမ် ၇၉', $product->product_name_my);
        $this->assertSame('家庭 79', $product->product_name_zh);
        $this->assertSame('Fiber', $product->product_line_en);
        $this->assertSame('ဖိုင်ဘာ', $product->product_line_my);
        $this->assertSame('光纤', $product->product_line_zh);
        $this->assertSame('Fiber', $sameLineProduct->product_line_en);
        $this->assertSame('ဖိုင်ဘာ', $sameLineProduct->product_line_my);
        $this->assertSame('光纤', $sameLineProduct->product_line_zh);
        $this->assertNull($otherLineProduct->product_line_en);
        $this->assertSame(4, $product->sort_order);
        $this->assertSame('#123456', $product->display_color);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => ActivityLogName::Package->value,
            'event' => ActivityLogEvent::Updated->value,
            'description' => 'package_updated',
        ]);
        $packageLog = Activity::query()->where('description', 'package_updated')->firstOrFail();
        $this->assertSame(['236'], $packageLog->properties->get('product_id'));
        $this->assertDatabaseHas('activity_log', [
            'log_name' => ActivityLogName::Network->value,
            'event' => ActivityLogEvent::Updated->value,
            'description' => 'network_updated',
        ]);
        $networkLog = Activity::query()->where('description', 'network_updated')->latest('id')->firstOrFail();
        $this->assertSame(['236', 'ftth-100'], $networkLog->properties->get('product_id'));

        $this->actingAs($admin, 'web')
            ->get('/packages/cg-net-products')
            ->assertInertia(
                fn($page) => $page
                    ->where('products.0.product_line', 'CG-NET')
                    ->where('products.0.product_line_en', 'Fiber')
                    ->where('products.0.product_line_my', 'ဖိုင်ဘာ')
                    ->where('products.0.product_line_zh', '光纤'),
            );
    }

    public function test_admin_catalog_rejects_package_and_network_names_over_100_characters(): void
    {
        RolePermissionSeeder::sync();
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $product = CgNetProduct::query()->create([...$this->productAttributes('CG_NET', '236', 'CG-NET 79', 79)]);
        $tooLong = str_repeat('x', 101);

        $this->actingAs($admin, 'web')
            ->put('/packages/cg-net-products/' . $product->id, [
                'is_active' => true,
                'is_special' => false,
                'product_name_en' => $tooLong,
                'product_name_my' => null,
                'product_name_zh' => null,
                'sort_order' => 0,
                'display_color' => '#123456',
            ])
            ->assertSessionHasErrors('product_name_en');

        $this->actingAs($admin, 'web')
            ->put('/packages/cg-net-products/line', [
                'line' => 'CG-NET',
                'product_line_en' => null,
                'product_line_my' => null,
                'product_line_zh' => $tooLong,
            ])
            ->assertSessionHasErrors('product_line_zh');

        $this->actingAs($admin, 'web')
            ->put('/packages/cg-net-products/bulk-update', [
                'products' => [
                    [
                        'id' => $product->id,
                        'is_active' => true,
                        'is_special' => false,
                        'product_name_en' => null,
                        'product_name_my' => $tooLong,
                        'product_name_zh' => null,
                        'sort_order' => 0,
                        'display_color' => '#123456',
                    ],
                ],
                'lines' => [
                    [
                        'line' => 'CG-NET',
                        'product_line_en' => null,
                        'product_line_my' => null,
                        'product_line_zh' => $tooLong,
                    ],
                ],
            ])
            ->assertSessionHasErrors(['products.0.product_name_my', 'lines.0.product_line_zh']);
    }

    public function test_admin_catalog_rejects_display_orders_above_9999(): void
    {
        RolePermissionSeeder::sync();
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $product = CgNetProduct::query()->create([...$this->productAttributes('CG_NET', '236', 'CG-NET 79', 79)]);

        $this->actingAs($admin, 'web')
            ->put('/packages/cg-net-products/' . $product->id, [
                'is_active' => true,
                'is_special' => false,
                'product_name_en' => null,
                'product_name_my' => null,
                'product_name_zh' => null,
                'sort_order' => 10000,
                'display_color' => '#123456',
            ])
            ->assertSessionHasErrors('sort_order');

        $this->actingAs($admin, 'web')
            ->put('/packages/cg-net-products/' . $product->id, [
                'is_active' => true,
                'is_special' => false,
                'product_name_en' => null,
                'product_name_my' => null,
                'product_name_zh' => null,
                'sort_order' => 9999,
                'display_color' => '#123456',
            ])
            ->assertRedirect();

        $this->actingAs($admin, 'web')
            ->put('/packages/cg-net-products/bulk-update', [
                'products' => [
                    [
                        'id' => $product->id,
                        'is_active' => true,
                        'is_special' => false,
                        'product_name_en' => null,
                        'product_name_my' => null,
                        'product_name_zh' => null,
                        'sort_order' => 10000,
                        'display_color' => '#123456',
                    ],
                ],
            ])
            ->assertSessionHasErrors('products.0.sort_order');

        $this->actingAs($admin, 'web')
            ->put('/packages/cg-net-products/bulk-update', [
                'products' => [
                    [
                        'id' => $product->id,
                        'is_active' => true,
                        'is_special' => false,
                        'product_name_en' => null,
                        'product_name_my' => null,
                        'product_name_zh' => null,
                        'sort_order' => 9999,
                        'display_color' => '#123456',
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'packages.cg_net_catalog.updated');

        $this->assertSame(9999, $product->fresh()->sort_order);
    }

    public function test_admin_can_bulk_update_package_and_network_rows(): void
    {
        RolePermissionSeeder::sync();
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $product = CgNetProduct::query()->create([
            ...$this->productAttributes('CG_NET', '236', 'CG-NET 79', 79),
            'product_name_en' => 'Home 79',
            'product_name_my' => 'အိမ် ၇၉',
            'product_name_zh' => '家庭 79',
        ]);
        $sameLineProduct = CgNetProduct::query()->create([
            ...$this->productAttributes('FTTH', 'ftth-100', 'FTTH 100', 100),
        ]);
        $otherLineProduct = CgNetProduct::query()->create([
            ...$this->productAttributes('FTTH', 'ftth-200', 'FTTH 200', 200),
            'product_line' => 'Other line',
        ]);

        $this->actingAs($admin, 'web')
            ->put('/packages/cg-net-products/bulk-update', [
                'products' => [
                    [
                        'id' => $product->id,
                        'is_active' => false,
                        'is_special' => true,
                        'product_name_en' => '  Home 79 Plus  ',
                        'product_name_my' => 'အိမ် ၇၉ ပို',
                        'product_name_zh' => '家庭 79 Plus',
                        'sort_order' => 5,
                        'display_color' => '#123456',
                    ],
                    [
                        'id' => $sameLineProduct->id,
                        'is_active' => true,
                        'is_special' => false,
                        'product_name_en' => 'Fiber 100',
                        'product_name_my' => null,
                        'product_name_zh' => '光纤 100',
                        'sort_order' => 6,
                        'display_color' => '#654321',
                    ],
                ],
                'lines' => [
                    [
                        'line' => 'CG-NET',
                        'product_line_en' => '  Fiber  ',
                        'product_line_my' => '  ဖိုင်ဘာ  ',
                        'product_line_zh' => '  光纤  ',
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'packages.cg_net_catalog.updated')
            ->assertSessionHas('success_secondary', 'packages.cg_net_catalog.network_updated');

        $this->actingAs($admin, 'web')
            ->get('/packages/cg-net-products')
            ->assertInertia(
                fn($page) => $page
                    ->where('flash.success', 'packages.cg_net_catalog.updated')
                    ->where('flash.success_secondary', 'packages.cg_net_catalog.network_updated'),
            );

        $product->refresh();
        $sameLineProduct->refresh();
        $otherLineProduct->refresh();

        $this->assertSame('Home 79 Plus', $product->product_name_en);
        $this->assertSame('အိမ် ၇၉ ပို', $product->product_name_my);
        $this->assertSame('家庭 79 Plus', $product->product_name_zh);
        $this->assertFalse($product->is_active);
        $this->assertTrue($product->is_special);
        $this->assertSame(5, $product->sort_order);
        $this->assertSame('#123456', $product->display_color);
        $this->assertSame('Fiber', $product->product_line_en);
        $this->assertSame('ဖိုင်ဘာ', $product->product_line_my);
        $this->assertSame('光纤', $product->product_line_zh);
        $this->assertSame('Fiber', $sameLineProduct->product_line_en);
        $this->assertSame('ဖိုင်ဘာ', $sameLineProduct->product_line_my);
        $this->assertSame('光纤', $sameLineProduct->product_line_zh);
        $this->assertSame('Fiber 100', $sameLineProduct->product_name_en);
        $this->assertNull($sameLineProduct->product_name_my);
        $this->assertSame('光纤 100', $sameLineProduct->product_name_zh);
        $this->assertSame(6, $sameLineProduct->sort_order);
        $this->assertSame('#654321', $sameLineProduct->display_color);
        $this->assertNull($otherLineProduct->product_line_en);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => ActivityLogName::Package->value,
            'event' => ActivityLogEvent::BulkUpdated->value,
            'description' => 'package_bulk_updated',
        ]);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => ActivityLogName::Network->value,
            'event' => ActivityLogEvent::BulkUpdated->value,
            'description' => 'network_bulk_updated',
        ]);
        $packageBulkLog = Activity::query()->where('description', 'package_bulk_updated')->firstOrFail();
        $this->assertSame(['236', 'ftth-100'], $packageBulkLog->properties->get('product_id'));
        $networkBulkLog = Activity::query()->where('description', 'network_bulk_updated')->firstOrFail();
        $this->assertSame(['236', 'ftth-100'], $networkBulkLog->properties->get('product_id'));
    }

    public function test_bulk_update_rolls_back_products_if_a_network_is_missing(): void
    {
        RolePermissionSeeder::sync();
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $product = CgNetProduct::query()->create([
            ...$this->productAttributes('CG_NET', '236', 'CG-NET 79', 79),
            'product_name_en' => 'Original name',
        ]);

        $this->actingAs($admin, 'web')
            ->put('/packages/cg-net-products/bulk-update', [
                'products' => [
                    [
                        'id' => $product->id,
                        'is_active' => true,
                        'is_special' => false,
                        'product_name_en' => 'Changed name',
                        'product_name_my' => null,
                        'product_name_zh' => null,
                        'sort_order' => 0,
                        'display_color' => '#123456',
                    ],
                ],
                'lines' => [
                    [
                        'line' => 'Missing network',
                        'product_line_en' => 'Missing',
                        'product_line_my' => null,
                        'product_line_zh' => null,
                    ],
                ],
            ])
            ->assertSessionHasErrors('line');

        $this->assertSame('Original name', $product->fresh()->product_name_en);
    }

    public function test_admin_package_catalog_accepts_cg_type_filter(): void
    {
        RolePermissionSeeder::sync();
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu']);
        CgNetProduct::query()->create([...$this->productAttributes('CG', 'router-310', 'CG Router 50M', 1500)]);
        CgNetProduct::query()->create([...$this->productAttributes('CG', 'legacy-cg-311', 'CG Legacy 50M', 1500)]);

        $this->actingAs($admin, 'web')
            ->get('/packages/cg-net-products?type=CG')
            ->assertOk()
            ->assertInertia(
                fn($page) => $page
                    ->component('Package/CgNetCatalog')
                    ->has('products', 2)
                    ->where('filters.type', 'CG')
                    ->where('products.0.type', 'CG')
                    ->where('products.1.type', 'CG'),
            );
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

    public function test_admin_catalog_sync_logs_a_synced_event(): void
    {
        RolePermissionSeeder::sync();
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $this->configureProvider();

        Http::fake([
            'provider.test/WalletApp/ServerCommand/GetTokenAPI*' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'token' => 'provider-access-token',
            ]),
            'provider.test/WalletApp/ServerCommand/CGNETProductInfoListAPI' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'result' => [],
            ]),
            'provider.test/WalletApp/ServerCommand/FTTHProductInfoListAPI' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'result' => [],
            ]),
            'provider.test/WalletApp/ServerCommand/CGRouterProductInfoListAPI' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'result' => [],
            ]),
        ]);

        $this->actingAs($admin, 'web')->post('/packages/cg-net-products/sync')->assertRedirect();

        $this->assertDatabaseHas('activity_log', [
            'log_name' => ActivityLogName::Package->value,
            'event' => ActivityLogEvent::Synced->value,
            'description' => 'package_catalog_synced',
        ]);
        $this->assertContains(
            ActivityLogEvent::Synced->value,
            ActivityLogName::eventMap()[ActivityLogName::Package->value],
        );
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
