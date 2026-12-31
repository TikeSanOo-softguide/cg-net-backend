<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\CgNetProduct;
use App\Models\PackageCardTemplate;
use App\Support\PackageCardTemplateDesign;
use Database\Seeders\PackageCardTemplateSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PackageCardTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_card_templates_with_mobile_preview_defaults(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu']);

        $this->actingAs($admin, 'web')
            ->get('/packages/card-templates')
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->component('Package/CardTemplates')
                    ->has('templates', 2)
                    ->where('templates.0.key', 'classic')
                    ->where('templates.0.is_default', true)
                    ->where('templates.0.design.fonts.price', 36)
                    ->where('templates.0.design.layout.columns', 2)
                    ->where('templates.0.design.layout.cardWidth', 179)
                    ->where('templates.0.design.layout.cardHeight', 232)
                    ->where('templates.0.design.layout.showBorder', false)
                    ->where('templates.0.design.layout.borderStyle', 'solid')
                    ->where('templates.0.design.layout.borderWidth', 1)
                    ->where('templates.0.design.layout.buyNowStyle', 'text')
                    ->where('templates.0.design.layout.buyButtonSize', 'md')
                    ->where('templates.0.design.layout.buyButtonRadius', 30)
                    ->where('templates.0.design.layout.showShadow', false)
                    ->where('templates.0.design.layout.shadowY', 6)
                    ->where('templates.0.design.layout.shadowBlur', 16)
                    ->where('templates.0.design.layout.showPageBackground', false)
                    ->where('templates.0.design.layout.pageBackgroundUrl', '')
                    ->where('templates.0.design.colors.shadow', '#0F172A')
                    ->where('templates.0.design.colors.border', '#E5E7EB')
                    ->has('templates.0.design.features', 2)
                    ->where('templates.0.design.features.0.en', 'Unlimited Data')
                    ->where('templates.1.key', 'highlight')
                    ->where('templates.1.name', 'Image Design')
                    ->where('templates.1.design.layout.variant', 'highlight')
                    ->where('templates.0.design.layout.showPromo', false)
                    ->where('templates.0.design.layout.promoPosition', 'top')
                    ->missing('templates.1.design.layout.promoPosition')
                    ->missing('templates.1.design.colors')
                    ->missing('templates.1.design.fonts')
                    ->missing('templates.1.design.preview')
                    ->missing('templates.1.design.features')
                    ->missing('templates.1.design.promoProducts')
                    ->where('templates.0.design.promoProducts', [])
                    ->where('templates.0.design.cardImages', [])
                    ->where('templates.1.design.cardImages', [])
                    ->where('templates.0.design.tabs.show', true)
                    ->where('templates.0.design.tabs.showBorder', true)
                    ->where('templates.0.design.tabs.borderWidth', 1)
                    ->where('templates.0.design.tabs.height', 50)
                    ->where('templates.0.design.tabs.radius', 8)
                    ->where('templates.0.design.tabs.fontSize', 15)
                    ->where('templates.0.design.tabs.background', '#FFFFFF')
                    ->where('templates.0.design.tabs.border', '#E8EEF5')
                    ->where('templates.0.design.tabs.text', '#616A78')
                    ->where('templates.0.design.tabs.activeBackground', '#EBEBFB')
                    ->where('templates.0.design.tabs.activeText', '#0100CA')
                    ->has('templates.0.design.tabs.items', 3)
                    ->where('templates.0.design.tabs.items.0.catalog', 'cgNet')
                    ->where('templates.0.design.tabs.items.0.label.en', 'CG-NET')
                    ->where('templates.0.design.tabs.items.2.catalog', 'cg')
                    ->where('templates.0.design.tabs.items.2.label.en', 'CG Router')
                    ->has('promoPositions', 2)
                    ->where('promoPositions.0', 'top')
                    ->where('promoPositions.1', 'left-corner')
                    ->has('catalogs.cgNet')
                    ->has('catalogs.ftth')
                    ->has('catalogs.cg')
                    ->where('layoutLimits.cardWidth.min', 150)
                    ->where('layoutLimits.cardWidth.max', 370)
                    ->where('layoutLimits.cardHeight.min', 200)
                    ->where('layoutLimits.cardHeight.max', 360)
                    ->where('layoutLimits.oneColumnCardHeight.min', 140)
                    ->where('layoutLimits.oneColumnCardHeight.max', 360),
            );
    }

    public function test_preview_catalogs_come_from_saved_products(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu']);

        CgNetProduct::query()->create([
            'type' => 'CG_NET',
            'product_id' => '273',
            'product_name' => 'CG-NET 12G',
            'product_name_en' => 'CG-NET 12G',
            'product_price' => 10,
            'month_cycle' => 20,
            'month_cycle_unit' => '天',
            'product_line' => 'CG-NET',
            'product_line_en' => 'CG-NET111111',
            'product_speed' => 'Unlimited',
            'total_data' => '12G',
            'display_color' => '#00cc33',
            'is_active' => true,
            'is_available' => true,
            'sort_order' => 0,
        ]);
        CgNetProduct::query()->create([
            'type' => 'FTTH',
            'product_id' => '148',
            'product_name' => 'FTTH 100M',
            'product_price' => 2000,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'FTTH',
            'product_speed' => '100M',
            'is_active' => true,
            'is_available' => true,
        ]);
        CgNetProduct::query()->create([
            'type' => 'CG',
            'product_id' => '240',
            'product_name' => 'CG 20M',
            'product_price' => 199,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'CG',
            'product_speed' => '20M',
            'is_active' => true,
            'is_available' => true,
        ]);
        CgNetProduct::query()->create([
            'type' => 'CG_NET',
            'product_id' => '999',
            'product_name' => 'Hidden package',
            'product_price' => 1,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'CG-NET',
            'product_speed' => '10M',
            'is_active' => false,
            'is_available' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->get('/packages/card-templates')
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->component('Package/CardTemplates')
                    ->has('catalogs.cgNet', 1)
                    ->where('catalogs.cgNet.0.productID', '273')
                    ->where('catalogs.cgNet.0.productLineEn', 'CG-NET111111')
                    ->where('catalogs.cgNet.0.displayColor', '#00cc33')
                    ->has('catalogs.ftth', 1)
                    ->where('catalogs.ftth.0.productID', '148')
                    ->has('catalogs.cg', 1)
                    ->where('catalogs.cg.0.productID', '240'),
            );
    }

    public function test_admin_can_customize_template_design_and_preview_text(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'classic')->firstOrFail();
        $design = PackageCardTemplateDesign::defaults('classic');
        $design['fonts']['price'] = 40;
        $design['fonts']['title'] = 14;
        $design['fonts']['period'] = 15;
        $design['fonts']['badgeValue'] = 24;
        $design['layout']['columns'] = 1;
        $design['layout']['cardWidth'] = 360;
        $design['layout']['cardHeight'] = 152;
        $design['layout']['promoPosition'] = 'left-corner';
        $design['layout']['showBorder'] = true;
        $design['layout']['borderStyle'] = 'dashed';
        $design['layout']['borderWidth'] = 3;
        $design['layout']['buyNowStyle'] = 'button';
        $design['layout']['buyButtonSize'] = 'lg';
        $design['layout']['buyButtonRadius'] = 12;
        $design['layout']['showShadow'] = true;
        $design['layout']['shadowX'] = 2;
        $design['layout']['shadowY'] = 8;
        $design['layout']['shadowBlur'] = 24;
        $design['layout']['shadowSpread'] = 1;
        $design['layout']['shadowOpacity'] = 35;
        $design['tabs']['show'] = true;
        $design['tabs']['showBorder'] = false;
        $design['tabs']['borderWidth'] = 2;
        $design['tabs']['height'] = 58;
        $design['tabs']['radius'] = 16;
        $design['tabs']['fontSize'] = 14;
        $design['tabs']['background'] = '#101010';
        $design['tabs']['border'] = '#202020';
        $design['tabs']['text'] = '#303030';
        $design['tabs']['activeBackground'] = '#404040';
        $design['tabs']['activeText'] = '#505050';
        $design['tabs']['items'][1]['show'] = false;
        $design['tabs']['items'][0]['label']['en'] = 'CG Fiber';
        $design['tabs']['items'][] = [
            'catalog' => 'ftth',
            'show' => true,
            'label' => ['en' => 'Fiber Home', 'my' => 'Fiber Home', 'zh' => 'Fiber Home'],
        ];
        $design['promoProducts'] = ['cgNet:273', 'ftth:148'];
        $design['colors']['accent'] = '#DA3D20';
        $design['colors']['border'] = '#112233';
        $design['colors']['shadow'] = '#334455';
        $design['preview']['promo']['my'] = 'ပရိုမိုးရှင်း';
        $design['features'][] = [
            'en' => 'Free install',
            'my' => 'အခမဲ့ တပ်ဆင်',
            'zh' => '免费安装',
        ];

        $cgNetProduct = CgNetProduct::query()->create([
            'type' => 'CG_NET',
            'product_id' => '273',
            'product_name' => 'CG-NET 12G',
            'product_price' => 10,
            'month_cycle' => 20,
            'month_cycle_unit' => '天',
            'product_line' => 'CG-NET',
            'product_speed' => 'Unlimited',
            'is_active' => true,
            'is_available' => true,
        ]);
        $ftthProduct = CgNetProduct::query()->create([
            'type' => 'FTTH',
            'product_id' => '148',
            'product_name' => 'FTTH 100M',
            'product_price' => 2000,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'FTTH',
            'product_speed' => '100M',
            'is_active' => true,
            'is_available' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->put("/packages/card-templates/{$template->id}", [
                'name' => 'Classic Design Plus',
                'key' => 'classic',
                'is_active' => true,
                'is_default' => true,
                'design' => $design,
            ])
            ->assertRedirect();

        $template->refresh();
        $this->assertSame('Classic Design Plus', $template->name);
        $this->assertSame(40, $template->design['fonts']['price']);
        $this->assertSame(14, $template->design['fonts']['title']);
        $this->assertSame(15, $template->design['fonts']['period']);
        $this->assertSame(24, $template->design['fonts']['badgeValue']);
        $this->assertSame(1, $template->design['layout']['columns']);
        $this->assertSame(360, $template->design['layout']['cardWidth']);
        $this->assertSame(152, $template->design['layout']['cardHeight']);
        $this->assertSame('left-corner', $template->design['layout']['promoPosition']);
        $this->assertTrue($template->design['layout']['showBorder']);
        $this->assertSame('dashed', $template->design['layout']['borderStyle']);
        $this->assertSame(3, $template->design['layout']['borderWidth']);
        $this->assertSame('button', $template->design['layout']['buyNowStyle']);
        $this->assertSame('lg', $template->design['layout']['buyButtonSize']);
        $this->assertSame(12, $template->design['layout']['buyButtonRadius']);
        $this->assertTrue($template->design['layout']['showShadow']);
        $this->assertSame(2, $template->design['layout']['shadowX']);
        $this->assertSame(8, $template->design['layout']['shadowY']);
        $this->assertSame(24, $template->design['layout']['shadowBlur']);
        $this->assertSame(1, $template->design['layout']['shadowSpread']);
        $this->assertSame(35, $template->design['layout']['shadowOpacity']);
        $this->assertTrue($template->design['tabs']['show']);
        $this->assertFalse($template->design['tabs']['showBorder']);
        $this->assertSame(2, $template->design['tabs']['borderWidth']);
        $this->assertSame(58, $template->design['tabs']['height']);
        $this->assertSame(16, $template->design['tabs']['radius']);
        $this->assertSame(14, $template->design['tabs']['fontSize']);
        $this->assertSame('#101010', $template->design['tabs']['background']);
        $this->assertSame('#202020', $template->design['tabs']['border']);
        $this->assertSame('#303030', $template->design['tabs']['text']);
        $this->assertSame('#404040', $template->design['tabs']['activeBackground']);
        $this->assertSame('#505050', $template->design['tabs']['activeText']);
        $this->assertCount(4, $template->design['tabs']['items']);
        $this->assertFalse($template->design['tabs']['items'][1]['show']);
        $this->assertSame('CG Fiber', $template->design['tabs']['items'][0]['label']['en']);
        $this->assertSame('ftth', $template->design['tabs']['items'][3]['catalog']);
        $this->assertSame('Fiber Home', $template->design['tabs']['items'][3]['label']['en']);
        $this->assertSame([], $template->design['promoProducts']);
        $this->assertDatabaseHas('package_card_template_products', [
            'package_card_template_id' => $template->id,
            'cg_net_product_id' => $cgNetProduct->id,
            'image_path' => null,
            'is_promo' => true,
        ]);
        $this->assertDatabaseHas('package_card_template_products', [
            'package_card_template_id' => $template->id,
            'cg_net_product_id' => $ftthProduct->id,
            'image_path' => null,
            'is_promo' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->get('/packages/card-templates')
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->where('templates.0.key', 'classic')
                    ->where('templates.0.design.promoProducts', ['cgNet:273', 'ftth:148']),
            );

        $this->assertSame('#DA3D20', $template->design['colors']['accent']);
        $this->assertSame('#112233', $template->design['colors']['border']);
        $this->assertSame('#334455', $template->design['colors']['shadow']);
        $this->assertSame('ပရိုမိုးရှင်း', $template->design['preview']['promo']['my']);
        $this->assertCount(3, $template->design['features']);
        $this->assertSame('Free install', $template->design['features'][2]['en']);
    }

    public function test_invalid_promo_position_is_rejected(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'classic')->firstOrFail();
        $design = PackageCardTemplateDesign::defaults('classic');
        $design['layout']['promoPosition'] = 'bottom';

        $this->actingAs($admin, 'web')
            ->from('/packages/card-templates')
            ->put("/packages/card-templates/{$template->id}", [
                'name' => 'Classic Design',
                'key' => 'classic',
                'is_active' => true,
                'is_default' => true,
                'design' => $design,
            ])
            ->assertRedirect('/packages/card-templates')
            ->assertSessionHasErrors('design.layout.promoPosition');
    }

    public function test_invalid_buy_button_size_is_rejected(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'classic')->firstOrFail();
        $design = PackageCardTemplateDesign::defaults('classic');
        $design['layout']['buyNowStyle'] = 'button';
        $design['layout']['buyButtonSize'] = 'xl';

        $this->actingAs($admin, 'web')
            ->from('/packages/card-templates')
            ->put("/packages/card-templates/{$template->id}", [
                'name' => 'Classic Design',
                'key' => 'classic',
                'is_active' => true,
                'is_default' => true,
                'design' => $design,
            ])
            ->assertRedirect('/packages/card-templates')
            ->assertSessionHasErrors('design.layout.buyButtonSize');
    }

    public function test_invalid_buy_now_style_is_rejected(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'classic')->firstOrFail();
        $design = PackageCardTemplateDesign::defaults('classic');
        $design['layout']['buyNowStyle'] = 'outline';

        $this->actingAs($admin, 'web')
            ->from('/packages/card-templates')
            ->put("/packages/card-templates/{$template->id}", [
                'name' => 'Classic Design',
                'key' => 'classic',
                'is_active' => true,
                'is_default' => true,
                'design' => $design,
            ])
            ->assertRedirect('/packages/card-templates')
            ->assertSessionHasErrors('design.layout.buyNowStyle');
    }

    public function test_invalid_tab_height_is_rejected(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'highlight')->firstOrFail();
        $design = PackageCardTemplateDesign::defaults('highlight');
        $design['tabs']['height'] = 120;

        $this->actingAs($admin, 'web')
            ->from('/packages/card-templates')
            ->put("/packages/card-templates/{$template->id}", [
                'name' => 'Image Design',
                'key' => 'highlight',
                'is_active' => true,
                'is_default' => false,
                'design' => $design,
            ])
            ->assertRedirect('/packages/card-templates')
            ->assertSessionHasErrors('design.tabs.height');
    }

    public function test_invalid_tab_catalog_is_rejected(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'highlight')->firstOrFail();
        $design = PackageCardTemplateDesign::defaults('highlight');
        $design['tabs']['items'][0]['catalog'] = 'unknown';

        $this->actingAs($admin, 'web')
            ->from('/packages/card-templates')
            ->put("/packages/card-templates/{$template->id}", [
                'name' => 'Image Design',
                'key' => 'highlight',
                'is_active' => true,
                'is_default' => false,
                'design' => $design,
            ])
            ->assertRedirect('/packages/card-templates')
            ->assertSessionHasErrors('design.tabs.items.0.catalog');
    }

    public function test_invalid_border_style_is_rejected(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'classic')->firstOrFail();
        $design = PackageCardTemplateDesign::defaults('classic');
        $design['layout']['showBorder'] = true;
        $design['layout']['borderStyle'] = 'double';

        $this->actingAs($admin, 'web')
            ->from('/packages/card-templates')
            ->put("/packages/card-templates/{$template->id}", [
                'name' => 'Classic Design',
                'key' => 'classic',
                'is_active' => true,
                'is_default' => true,
                'design' => $design,
            ])
            ->assertRedirect('/packages/card-templates')
            ->assertSessionHasErrors('design.layout.borderStyle');
    }

    public function test_invalid_promo_product_key_is_rejected(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'classic')->firstOrFail();
        $design = PackageCardTemplateDesign::defaults('classic');
        $design['promoProducts'] = ['unknown:123'];

        $this->actingAs($admin, 'web')
            ->from('/packages/card-templates')
            ->put("/packages/card-templates/{$template->id}", [
                'name' => 'Classic Design',
                'key' => 'classic',
                'is_active' => true,
                'is_default' => true,
                'design' => $design,
            ])
            ->assertRedirect('/packages/card-templates')
            ->assertSessionHasErrors('design.promoProducts.0');
    }

    public function test_font_size_outside_limit_is_rejected(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'classic')->firstOrFail();
        $design = PackageCardTemplateDesign::defaults('classic');
        $design['fonts']['price'] = 80;

        $this->actingAs($admin, 'web')
            ->from('/packages/card-templates')
            ->put("/packages/card-templates/{$template->id}", [
                'name' => 'Classic',
                'key' => 'classic',
                'is_active' => true,
                'is_default' => true,
                'design' => $design,
            ])
            ->assertRedirect('/packages/card-templates')
            ->assertSessionHasErrors('design.fonts.price');

        $this->assertSame(36, $template->fresh()->design['fonts']['price']);
    }

    public function test_two_column_card_width_cannot_exceed_compact_limit(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'classic')->firstOrFail();
        $design = PackageCardTemplateDesign::defaults('classic');
        $design['layout']['columns'] = 2;
        $design['layout']['cardWidth'] = 240;

        $this->actingAs($admin, 'web')
            ->from('/packages/card-templates')
            ->put("/packages/card-templates/{$template->id}", [
                'name' => 'Classic',
                'key' => 'classic',
                'is_active' => true,
                'is_default' => true,
                'design' => $design,
            ])
            ->assertRedirect('/packages/card-templates')
            ->assertSessionHasErrors('design.layout.cardWidth');

        $this->assertSame(179, $template->fresh()->normalizedDesign()['layout']['cardWidth']);
    }

    public function test_one_column_card_height_must_be_smaller_than_width(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'classic')->firstOrFail();
        $design = PackageCardTemplateDesign::defaults('classic');
        $design['layout']['columns'] = 1;
        $design['layout']['cardWidth'] = 360;
        $design['layout']['cardHeight'] = 360;

        $this->actingAs($admin, 'web')
            ->from('/packages/card-templates')
            ->put("/packages/card-templates/{$template->id}", [
                'name' => 'Classic',
                'key' => 'classic',
                'is_active' => true,
                'is_default' => true,
                'design' => $design,
            ])
            ->assertRedirect('/packages/card-templates')
            ->assertSessionHasErrors('design.layout.cardHeight');
    }

    public function test_admin_can_create_custom_template_and_cannot_delete_default(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.create', 'packages.delete']);

        $this->actingAs($admin, 'web')
            ->post('/packages/card-templates', [
                'name' => 'Weekend Card',
                'key' => 'weekend-card',
                'is_active' => true,
                'is_default' => false,
                'design' => PackageCardTemplateDesign::defaults('highlight'),
            ])
            ->assertRedirect();

        $created = PackageCardTemplate::query()->where('key', 'weekend-card')->first();
        $this->assertNotNull($created);
        $this->assertSame('highlight', $created->design['layout']['variant']);

        $default = PackageCardTemplate::query()->where('is_default', true)->firstOrFail();

        $this->actingAs($admin, 'web')
            ->from('/packages/card-templates')
            ->delete("/packages/card-templates/{$default->id}")
            ->assertRedirect('/packages/card-templates')
            ->assertSessionHasErrors('template');

        $this->assertDatabaseHas('package_card_templates', ['id' => $default->id]);
    }

    public function test_admin_can_upload_page_background_and_preview_returns_public_url(): void
    {
        Storage::fake('public');
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'classic')->firstOrFail();

        $design = PackageCardTemplateDesign::defaults('classic');
        $design['layout']['showPageBackground'] = true;
        $design['layout']['pageBackgroundUrl'] = '';
        $image = UploadedFile::fake()->image('background.jpg', 900, 1600);

        $this->actingAs($admin, 'web')
            ->post("/packages/card-templates/{$template->id}", [
                '_method' => 'PUT',
                'name' => $template->name,
                'key' => $template->key,
                'is_active' => true,
                'is_default' => true,
                'design' => $design,
                'page_background' => $image,
            ])
            ->assertRedirect();

        $template->refresh();
        $storedPath = $template->design['layout']['pageBackgroundUrl'] ?? '';
        $this->assertNotSame('', $storedPath);
        $this->assertTrue($template->design['layout']['showPageBackground']);
        Storage::disk('public')->assertExists($storedPath);

        $this->actingAs($admin, 'web')
            ->get('/packages/card-templates')
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->where('templates.0.id', $template->id)
                    ->where('templates.0.design.layout.pageBackgroundUrl', Storage::disk('public')->url($storedPath)),
            );
    }

    public function test_admin_can_remove_page_background_and_file_is_deleted(): void
    {
        Storage::fake('public');
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'classic')->firstOrFail();

        $initialPath = Storage::disk('public')->putFile(
            'package-card-templates',
            UploadedFile::fake()->image('initial.jpg', 900, 1600),
        );
        $this->assertIsString($initialPath);
        Storage::disk('public')->assertExists($initialPath);

        $design = PackageCardTemplateDesign::defaults('classic');
        $design['layout']['showPageBackground'] = true;
        $design['layout']['pageBackgroundUrl'] = Storage::disk('public')->url($initialPath);

        $template->update(['design' => PackageCardTemplateDesign::normalize($design)]);

        $this->actingAs($admin, 'web')
            ->post("/packages/card-templates/{$template->id}", [
                '_method' => 'PUT',
                'name' => $template->name,
                'key' => $template->key,
                'is_active' => true,
                'is_default' => true,
                'design' => $design,
                'remove_page_background' => true,
            ])
            ->assertRedirect();

        $template->refresh();
        $this->assertSame('', $template->design['layout']['pageBackgroundUrl']);
        Storage::disk('public')->assertMissing($initialPath);
    }

    public function test_guest_and_unauthorized_admin_cannot_manage_templates(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);

        $this->get('/packages/card-templates')->assertRedirect();

        $this->autoGrantPermissions = false;
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'web')
            ->get('/packages/card-templates')
            ->assertForbidden();
    }

    public function test_promo_template_is_removed_and_promo_variant_is_rejected(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.create']);

        $this->assertDatabaseCount('package_card_templates', 2);
        $this->assertDatabaseMissing('package_card_templates', ['key' => 'promo']);
        $this->assertDatabaseHas('package_card_templates', ['key' => 'classic', 'name' => 'Classic Design']);
        $this->assertDatabaseHas('package_card_templates', ['key' => 'highlight', 'name' => 'Image Design']);

        $design = PackageCardTemplateDesign::defaults('classic');
        $design['layout']['variant'] = 'promo';

        $this->actingAs($admin, 'web')
            ->from('/packages/card-templates')
            ->post('/packages/card-templates', [
                'name' => 'Promo Copy',
                'key' => 'promo-copy',
                'is_active' => true,
                'is_default' => false,
                'design' => $design,
            ])
            ->assertRedirect('/packages/card-templates')
            ->assertSessionHasErrors('design.layout.variant');
    }

    public function test_admin_can_upload_remove_and_delete_package_card_images(): void
    {
        Storage::fake('public');
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update', 'packages.delete']);
        $template = PackageCardTemplate::query()->where('key', 'highlight')->firstOrFail();
        $cgNetProduct = CgNetProduct::query()->create([
            'type' => 'CG_NET',
            'product_id' => '273',
            'product_name' => 'CG-NET 273',
            'product_price' => 10,
            'month_cycle' => 20,
            'month_cycle_unit' => '天',
            'product_line' => 'CG-NET',
            'product_speed' => 'Unlimited',
            'is_active' => true,
            'is_available' => true,
        ]);
        $ftthProduct = CgNetProduct::query()->create([
            'type' => 'FTTH',
            'product_id' => '273',
            'product_name' => 'FTTH 273',
            'product_price' => 2000,
            'month_cycle' => 1,
            'month_cycle_unit' => '月',
            'product_line' => 'FTTH',
            'product_speed' => '100M',
            'is_active' => true,
            'is_available' => true,
        ]);

        $design = PackageCardTemplateDesign::defaults('highlight');
        $this->actingAs($admin, 'web')
            ->post("/packages/card-templates/{$template->id}", [
                '_method' => 'PUT',
                'name' => $template->name,
                'key' => $template->key,
                'is_active' => true,
                'is_default' => false,
                'design' => $design,
                'card_images' => [
                    'cgNet:273' => UploadedFile::fake()->image('cg-net.jpg', 600, 400),
                    'ftth:273' => UploadedFile::fake()->image('ftth.jpg', 600, 400),
                ],
            ], ['Content-Type' => 'multipart/form-data'])
            ->assertRedirect();

        $template->refresh();
        $this->assertSame(['layout', 'tabs'], array_keys($template->design));
        $this->assertCount(3, $template->design['tabs']['items']);
        $items = $template->productItems()->get()->keyBy('cg_net_product_id');
        $storedPath = $items[$cgNetProduct->id]->image_path ?? '';
        $ftthPath = $items[$ftthProduct->id]->image_path ?? '';
        $this->assertNotSame('', $storedPath);
        $this->assertNotSame('', $ftthPath);
        $this->assertNotSame($storedPath, $ftthPath);
        Storage::disk('public')->assertExists([$storedPath, $ftthPath]);

        $publicUrl = Storage::disk('public')->url($storedPath);
        $ftthUrl = Storage::disk('public')->url($ftthPath);

        $this->actingAs($admin, 'web')
            ->get('/packages/card-templates')
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->where('templates.1.key', 'highlight')
                    ->where('templates.1.design.cardImages.cgNet:273', $publicUrl)
                    ->where('templates.1.design.cardImages.ftth:273', $ftthUrl),
            );

        $this->actingAs($admin, 'web')
            ->post("/packages/card-templates/{$template->id}", [
                '_method' => 'PUT',
                'name' => $template->name,
                'key' => $template->key,
                'is_active' => true,
                'is_default' => false,
                'design' => $design,
                'remove_card_images' => ['cgNet:273'],
            ], ['Content-Type' => 'multipart/form-data'])
            ->assertRedirect();

        $template->refresh();
        $this->assertDatabaseMissing('package_card_template_products', [
            'package_card_template_id' => $template->id,
            'cg_net_product_id' => $cgNetProduct->id,
        ]);
        $this->assertDatabaseHas('package_card_template_products', [
            'package_card_template_id' => $template->id,
            'cg_net_product_id' => $ftthProduct->id,
            'image_path' => $ftthPath,
        ]);
        Storage::disk('public')->assertMissing($storedPath);
        Storage::disk('public')->assertExists($ftthPath);

        $this->delete("/packages/card-templates/{$template->id}")->assertRedirect();
        $this->assertDatabaseMissing('package_card_template_products', [
            'cg_net_product_id' => $ftthProduct->id,
        ]);
        Storage::disk('public')->assertMissing($ftthPath);
    }

    public function test_legacy_image_design_only_exposes_and_saves_image_settings(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'highlight')->firstOrFail();
        $legacy = PackageCardTemplateDesign::defaults('classic');
        $legacy['layout']['variant'] = 'highlight';
        $legacy['layout']['columns'] = 1;
        $legacy['layout']['cardWidth'] = 340;
        $legacy['layout']['cardHeight'] = 172;
        $legacy['layout']['showPageBackground'] = true;
        $legacy['layout']['showPromo'] = true;
        $legacy['tabs']['height'] = 56;
        $template->update(['design' => $legacy]);

        $this->actingAs($admin, 'web')->get('/packages/card-templates')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('templates.1.design.layout.cardWidth', 340)
                ->where('templates.1.design.layout.showPageBackground', true)
                ->where('templates.1.design.tabs.height', 56)
                ->missing('templates.1.design.layout.showPromo')
                ->missing('templates.1.design.features'));

        $this->put("/packages/card-templates/{$template->id}", [
            'name' => $template->name,
            'key' => $template->key,
            'is_active' => true,
            'is_default' => false,
            'design' => $legacy,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $saved = $template->fresh()->design;
        $this->assertSame(['layout', 'tabs'], array_keys($saved));
        $this->assertSame([
            'variant' => 'highlight',
            'radius' => 8,
            'columns' => 1,
            'cardWidth' => 340,
            'cardHeight' => 172,
            'showPageBackground' => true,
            'pageBackgroundUrl' => '',
        ], $saved['layout']);
        $this->assertSame(56, $saved['tabs']['height']);
    }

    public function test_multipart_image_creation_preserves_empty_tab_list(): void
    {
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.create']);
        $design = PackageCardTemplateDesign::defaults('highlight');
        unset($design['tabs']['items']);

        $this->actingAs($admin, 'web')
            ->post('/packages/card-templates', [
                'name' => 'Image Layout',
                'key' => 'image-layout',
                'is_active' => '1',
                'is_default' => '0',
                'design' => $design,
            ], ['Content-Type' => 'multipart/form-data'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $saved = PackageCardTemplate::query()->where('key', 'image-layout')->firstOrFail()->design;
        $this->assertSame(['layout', 'tabs'], array_keys($saved));
        $this->assertSame([], $saved['tabs']['items']);
        $this->assertSame(2, $saved['layout']['columns']);
        $this->assertSame(179, $saved['layout']['cardWidth']);
        $this->assertDatabaseCount('package_card_template_products', 0);
    }

    public function test_classic_design_reloads_saved_promotion_and_ignores_package_card_images(): void
    {
        Storage::fake('public');
        RolePermissionSeeder::sync();
        $this->seed(PackageCardTemplateSeeder::class);
        $admin = Admin::factory()->create();
        $admin->givePermissionTo(['packages.menu', 'packages.update']);
        $template = PackageCardTemplate::query()->where('key', 'classic')->firstOrFail();
        $product = CgNetProduct::query()->create([
            'type' => 'CG_NET',
            'product_id' => '273',
            'product_name' => 'CG-NET 273',
            'product_price' => 10,
            'month_cycle' => 20,
            'month_cycle_unit' => '天',
            'product_line' => 'CG-NET',
            'product_speed' => 'Unlimited',
            'is_active' => true,
            'is_available' => true,
        ]);

        $design = PackageCardTemplateDesign::defaults('classic');
        $design['layout']['showPromo'] = '1';
        $design['layout']['promoPosition'] = 'left-corner';
        $design['preview']['promo']['en'] = 'Weekend deal';
        $design['cardImages'] = ['cgNet:273' => 'package-card-templates/cards/stale.jpg'];
        $design['promoProducts'] = ['cgNet:273'];

        $this->actingAs($admin, 'web')
            ->post("/packages/card-templates/{$template->id}", [
                '_method' => 'PUT',
                'name' => $template->name,
                'key' => $template->key,
                'is_active' => true,
                'is_default' => true,
                'design' => $design,
                'card_images' => ['cgNet:273' => UploadedFile::fake()->image('package.jpg', 600, 400)],
            ], ['Content-Type' => 'multipart/form-data'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $template->refresh();
        $this->assertSame([], $template->design['cardImages']);
        $this->assertSame([], $template->design['promoProducts']);
        $this->assertSame([], Storage::disk('public')->allFiles('package-card-templates/cards'));
        $this->assertDatabaseHas('package_card_template_products', [
            'package_card_template_id' => $template->id,
            'cg_net_product_id' => $product->id,
            'image_path' => null,
            'is_promo' => true,
        ]);

        $this->get('/packages/card-templates')
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->where('templates.0.key', 'classic')
                    ->where('templates.0.design.layout.showPromo', true)
                    ->where('templates.0.design.layout.promoPosition', 'left-corner')
                    ->where('templates.0.design.preview.promo.en', 'Weekend deal')
                    ->where('templates.0.design.promoProducts', ['cgNet:273']),
            );
    }
}
