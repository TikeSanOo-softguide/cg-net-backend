<?php

namespace Tests\Feature;

use App\Enums\AnnouncementType;
use App\Enums\NotificationCategory;
use App\Enums\NewsStatus;
use App\Enums\PushNotificationDeliveryType;
use App\Enums\PushScheduleStatus;
use App\Models\Admin;
use App\Models\Announcement;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Gallery;
use App\Models\News;
use App\Models\Promotion;
use App\Models\PushSchedule;
use App\Models\Service;
use App\Models\SocialLink;
use App\Models\User;
use App\Notifications\AdminPushNotification;
use App\Notifications\CampaignNotification;
use App\Services\Notification\PushNotificationService;
use App\Support\CmsPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CmsManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        foreach (CmsPermissions::all() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_super_admin_can_be_given_cms_permissions_after_cache_reset(): void
    {
        $admin = Admin::factory()->create(['username' => 'admin']);

        $permissions = collect(CmsPermissions::all())->map(
            fn(string $name) => Permission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ]),
        );

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin->givePermissionTo($permissions->all());

        $this->assertTrue($admin->hasPermissionTo('cms.view', 'web'));
        $this->assertTrue($admin->hasPermissionTo('cms.create', 'web'));
    }

    public function test_guests_cannot_view_cms_pages(): void
    {
        $this->get('/cms/promotions')->assertRedirect('/login');
        $this->get('/cms/news')->assertRedirect('/login');
    }

    public function test_admins_can_list_and_filter_promotions(): void
    {
        $admin = Admin::factory()->create();
        Promotion::factory()->create(['title_en' => 'Monsoon offer']);
        Promotion::factory()->create(['title_en' => 'Chinese banner', 'is_active' => false]);

        $this->actingAs($admin, 'web')
            ->get('/cms/promotions?search=Monsoon&status=active')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->component('Cms/promotion/Index')
                    ->has('items.data', 1)
                    ->where('items.data.0.title_en', 'Monsoon offer'),
            );
    }

    public function test_news_can_be_filtered_by_created_at_date_range(): void
    {
        $admin = Admin::factory()->create();
        News::factory()->create(['created_at' => '2026-09-09 23:59:59']);
        $matchingNews = News::factory()->create(['created_at' => '2026-09-10 00:00:00']);
        News::factory()->create(['created_at' => '2026-09-11 00:00:00']);

        $this->actingAs($admin, 'web')
            ->get('/cms/news?from=2026-09-10&to=2026-09-10')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('items.total', 1)
                    ->where('items.data.0.id', $matchingNews->id)
                    ->where('filters.from', '2026-09-10')
                    ->where('filters.to', '2026-09-10'),
            );
    }

    public function test_promotions_can_be_filtered_by_scheduled_start_and_end_dates(): void
    {
        $admin = Admin::factory()->create();
        Promotion::factory()->create(['start_date' => '2026-09-09', 'end_date' => '2026-09-10']);
        $matchingPromotion = Promotion::factory()->create([
            'start_date' => '2026-09-10',
            'end_date' => '2026-09-20',
        ]);
        Promotion::factory()->create(['start_date' => '2026-09-11', 'end_date' => '2026-09-21']);
        Promotion::factory()->create(['start_date' => null, 'end_date' => null]);

        $this->actingAs($admin, 'web')
            ->get('/cms/promotions?from=2026-09-10&to=2026-09-20')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('items.total', 1)
                    ->where('items.data.0.id', $matchingPromotion->id)
                    ->where('filters.from', '2026-09-10')
                    ->where('filters.to', '2026-09-20'),
            );
    }

    public function test_announcement_status_filter_uses_only_the_active_flag(): void
    {
        $admin = Admin::factory()->create();
        Announcement::factory()->create([
            'is_active' => true,
            'start_date' => now()->addDay(),
            'end_date' => now()->addDays(2),
        ]);
        Announcement::factory()->create([
            'is_active' => true,
            'start_date' => now()->subDays(2),
            'end_date' => now()->subDay(),
        ]);
        Announcement::factory()->create([
            'is_active' => false,
            'start_date' => now()->addDay(),
            'end_date' => now()->addDays(2),
        ]);

        $this->actingAs($admin, 'web')
            ->get('/notifications/announcement?status=active')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->component('Notification/announcement/Index')
                    ->has('announcement.data', 2)
                    ->where('announcement.data.0.is_active', true)
                    ->where('announcement.data.1.is_active', true),
            );

        $this->actingAs($admin, 'web')
            ->get('/notifications/announcement?status=inactive')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->component('Notification/announcement/Index')
                    ->has('announcement.data', 1)
                    ->where('announcement.data.0.is_active', false),
            );
    }

    public function test_announcements_can_be_filtered_by_scheduled_start_and_end_date_range(): void
    {
        $admin = Admin::factory()->create();

        Announcement::factory()->create([
            'start_date' => '2026-09-09 00:00:00',
            'end_date' => '2026-09-20 23:59:59',
        ]);
        Announcement::factory()->create([
            'start_date' => '2026-09-10 00:00:00',
            'end_date' => '2026-09-20 23:59:59',
        ]);
        Announcement::factory()->create([
            'start_date' => '2026-09-11 00:00:00',
            'end_date' => '2026-09-21 00:00:00',
        ]);
        Announcement::factory()->create([
            'start_date' => '2026-09-10 12:00:00',
            'end_date' => '2026-09-19 23:59:59',
        ]);

        $this->actingAs($admin, 'web')
            ->get('/notifications/announcement?from=2026-09-10&to=2026-09-20')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('announcement.total', 2)
                    ->where('filters.from', '2026-09-10')
                    ->where('filters.to', '2026-09-20'),
            );
    }

    public function test_announcement_form_submissions_preserve_list_filters(): void
    {
        $admin = Admin::factory()->create();
        $formData = [
            'type' => AnnouncementType::Announce->value,
            'title_en' => 'Announcement title',
            'title_zh' => 'Announcement title',
            'title_my' => 'Announcement title',
            'content_en' => 'Announcement content',
            'content_zh' => 'Announcement content',
            'content_my' => 'Announcement content',
            'is_active' => true,
        ];

        $this->actingAs($admin, 'web')
            ->from('/notifications/announcement?status=active')
            ->post('/notifications/announcement', $formData)
            ->assertRedirect('/notifications/announcement?status=active');

        $announcement = Announcement::query()->firstOrFail();

        $this->from('/notifications/announcement?status=inactive')
            ->put('/notifications/announcement/' . $announcement->id, $formData)
            ->assertRedirect('/notifications/announcement?status=inactive');
    }

    public function test_announcement_destroy_preserves_list_filters(): void
    {
        $admin = Admin::factory()->create();
        $announcement = Announcement::factory()->create();

        $this->actingAs($admin, 'web')
            ->from('/notifications/announcement?status=active')
            ->delete('/notifications/announcement/' . $announcement->id)
            ->assertRedirect('/notifications/announcement?status=active');
    }

    public function test_admins_can_create_update_and_delete_a_promotion(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'web')
            ->from('/cms/promotions?search=Summer&status=inactive')
            ->post('/cms/promotions', [
                'title_en' => 'Summer promo',
                'title_my' => 'Summer promo',
                'title_zh' => 'Summer promo',
                'description_en' => 'Save this month',
                'description_my' => 'Save this month',
                'description_zh' => 'Save this month',
                'slug' => 'summer-promo',
                'start_date' => '2026-08-01',
                'end_date' => '2026-08-31',
                'is_active' => '1',
                'image' => $this->fakeImage('promo.jpg'),
            ])
            ->assertRedirect('/cms/promotions?search=Summer&status=inactive');

        $promotion = Promotion::query()->firstOrFail();
        $this->assertSame('Summer promo', $promotion->title_en);
        $this->assertNotNull($promotion->image_url);
        $this->assertTrue(Storage::disk('public')->exists($promotion->image_url));

        $this->actingAs($admin, 'web')
            ->from('/cms/promotions?search=Summer&status=inactive')
            ->put('/cms/promotions/' . $promotion->id, [
                'title_en' => 'Summer promo updated',
                'title_my' => 'Summer promo updated',
                'title_zh' => 'Summer promo updated',
                'description_en' => 'Save this month',
                'description_my' => 'Save this month',
                'description_zh' => 'Save this month',
                'slug' => 'summer-promo',
                'start_date' => '2026-08-01',
                'end_date' => '2026-08-31',
                'is_active' => '0',
            ])
            ->assertRedirect('/cms/promotions?search=Summer&status=inactive');

        $this->assertSame('Summer promo updated', $promotion->fresh()->title_en);
        $this->assertFalse($promotion->fresh()->is_active);

        $this->actingAs($admin, 'web')
            ->from('/cms/promotions?search=Summer&status=inactive')
            ->delete('/cms/promotions/' . $promotion->id)
            ->assertRedirect('/cms/promotions?search=Summer&status=inactive');

        $this->assertSoftDeleted($promotion);
    }

    public function test_promotion_update_keeps_its_position_when_created_at_values_match(): void
    {
        $admin = Admin::factory()->create();
        $createdAt = now()->subMinute();
        $promotion = Promotion::factory()->create([
            'title_en' => 'Target promotion',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
        Promotion::factory()->count(15)->create([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
        $listingUrl = '/cms/promotions?page=2';

        $this->from($listingUrl)
            ->actingAs($admin, 'web')
            ->put('/cms/promotions/'.$promotion->id, [
                'title_en' => 'Updated target promotion',
                'title_my' => 'Updated target promotion',
                'title_zh' => 'Updated target promotion',
                'description_en' => 'Promotion description',
                'description_my' => 'Promotion description',
                'description_zh' => 'Promotion description',
                'slug' => $promotion->slug,
                'start_date' => now()->toDateString(),
                'end_date' => now()->addMonth()->toDateString(),
                'is_active' => '1',
            ])
            ->assertRedirect($listingUrl);

        $this->actingAs($admin, 'web')
            ->get($listingUrl)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('items.current_page', 2)
                    ->where('items.data.0.id', $promotion->id)
                    ->where('items.data.0.title_en', 'Updated target promotion'),
            );
    }

    public function test_news_update_returns_to_its_current_page(): void
    {
        $admin = Admin::factory()->create();
        $category = Category::factory()->create();
        $createdAt = now()->subDays(2);
        $news = News::factory()->create([
            'category_id' => $category->id,
            'title_en' => 'Target news',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
        News::factory()->count(15)->create([
            'category_id' => $category->id,
            'created_at' => now()->subDay(),
        ]);
        $listingUrl = '/cms/news?page=2';

        $this->from($listingUrl)
            ->actingAs($admin, 'web')
            ->put('/cms/news/'.$news->id, [
                'category_id' => $category->id,
                'title_en' => 'Updated target news',
                'title_zh' => 'Updated target news',
                'title_my' => 'Updated target news',
                'description_en' => 'Updated news description',
                'description_zh' => 'Updated news description',
                'description_my' => 'Updated news description',
                'slug' => $news->slug,
                'status' => NewsStatus::Draft->value,
                'image_url' => $news->image_url,
            ])
            ->assertRedirect($listingUrl);

        $this->actingAs($admin, 'web')
            ->get($listingUrl)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('items.current_page', 2)
                    ->where('items.data.0.id', $news->id)
                    ->where('items.data.0.title_en', 'Updated target news'),
            );
    }

    public function test_existing_banners_are_managed_under_cms(): void
    {
        $admin = Admin::factory()->create();
        Banner::factory()->create();

        $this->actingAs($admin, 'web')
            ->get('/cms/banners')
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page->component('Cms/banner/Index')->has('items.data', 1));

        $this->actingAs($admin, 'web')->get('/banners')->assertNotFound();
    }

    public function test_banners_can_be_filtered_by_scheduled_start_and_end_dates(): void
    {
        $admin = Admin::factory()->create();
        Banner::factory()->create(['start_date' => '2026-09-09', 'end_date' => '2026-09-10']);
        $matchingBanner = Banner::factory()->create([
            'start_date' => '2026-09-10',
            'end_date' => '2026-09-20',
        ]);
        Banner::factory()->create(['start_date' => '2026-09-11', 'end_date' => '2026-09-21']);
        Banner::factory()->create(['start_date' => null, 'end_date' => null]);

        $this->actingAs($admin, 'web')
            ->get('/cms/banners?from=2026-09-10&to=2026-09-20')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('items.total', 1)
                    ->where('items.data.0.id', $matchingBanner->id)
                    ->where('filters.from', '2026-09-10')
                    ->where('filters.to', '2026-09-20'),
            );
    }

    public function test_banner_update_cannot_exceed_a_limited_type_capacity(): void
    {
        $admin = Admin::factory()->create();
        Banner::factory()->create(['type' => 'app_entry']);
        $banner = Banner::factory()->create(['type' => 'web_background']);

        $this->actingAs($admin, 'web')
            ->from('/cms/banners')
            ->put('/cms/banners/' . $banner->id, [
                'type' => 'app_entry',
                'sort_order' => $banner->sort_order,
                'start_date' => null,
                'end_date' => null,
                'is_active' => true,
            ])
            ->assertRedirect('/cms/banners')
            ->assertSessionHasErrors('type');

        $this->assertSame('web_background', $banner->fresh()->type->value);
    }

    public function test_banner_update_keeps_its_slot_when_type_is_at_capacity(): void
    {
        $admin = Admin::factory()->create();
        $banner = Banner::factory()->create(['type' => 'app_entry']);

        $this->actingAs($admin, 'web')
            ->from('/cms/banners')
            ->put('/cms/banners/' . $banner->id, [
                'type' => 'app_entry',
                'sort_order' => $banner->sort_order,
                'start_date' => null,
                'end_date' => null,
                'is_active' => true,
            ])
            ->assertRedirect('/cms/banners');

        $this->assertSame('app_entry', $banner->fresh()->type->value);
    }

    public function test_banner_update_returns_to_its_current_page_when_sort_order_is_unchanged(): void
    {
        $admin = Admin::factory()->create();
        $banner = Banner::factory()->create([
            'type' => 'web_background',
            'sort_order' => 0,
        ]);
        Banner::factory()->count(15)->create([
            'type' => 'web_background',
            'sort_order' => 100,
        ]);
        $listingUrl = '/cms/banners?page=2';

        $this->from($listingUrl)
            ->actingAs($admin, 'web')
            ->put('/cms/banners/'.$banner->id, [
                'type' => 'web_background',
                'sort_order' => 0,
                'start_date' => null,
                'end_date' => null,
                'is_active' => true,
            ])
            ->assertRedirect($listingUrl);

        $this->actingAs($admin, 'web')
            ->get($listingUrl)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('items.current_page', 2)
                    ->where('items.data.0.id', $banner->id),
            );
    }

    public function test_news_can_be_created_with_category(): void
    {
        $admin = Admin::factory()->create();
        $category = Category::factory()->create(['name_en' => 'Offers', 'slug' => 'offers']);
        $this->actingAs($admin, 'web')
            ->post('/cms/news', [
                'category_id' => $category->id,
                'title_en' => 'Coverage update',
                'title_my' => 'Coverage update',
                'title_zh' => 'Coverage update',
                'description_en' => 'Fiber is now live.',
                'description_my' => 'Fiber is now live.',
                'description_zh' => 'Fiber is now live.',
                'slug' => 'coverage-update',
                'status' => NewsStatus::Published->value,
                'image' => $this->fakeImage('news.jpg'),
            ])
            ->assertRedirect('/cms/news');

        $news = News::query()->firstOrFail();
        $this->assertSame($category->id, $news->category_id);
        $this->assertNotNull($news->image_url);
        $this->assertTrue(Storage::disk('public')->exists($news->image_url));
    }

    public function test_services_can_be_created_updated_and_deleted_from_cms(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'web')
            ->get('/cms/services')
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page->component('Cms/service/Index'));

        $this->actingAs($admin, 'web')
            ->post('/cms/services', [
                'title_en' => 'Business Internet',
                'title_zh' => '商业宽带',
                'title_my' => 'စီးပွားရေးအင်တာနက်',
                'description_en' => 'Reliable business connectivity.',
                'description_zh' => '可靠的商业连接服务。',
                'description_my' => 'စစ်မှန်သောစီးပွားရေးကွန်ယက်ဆက်သွယ်မှု။',
                'slug' => 'business-internet',
                'status' => 'published',
                'image' => $this->fakeImage('service.jpg'),
            ])
            ->assertRedirect('/cms/services');

        $service = Service::query()->firstOrFail();
        $this->assertSame('Business Internet', $service->title_en);
        $this->assertNotNull($service->image_url);
        $this->assertTrue(Storage::disk('public')->exists($service->image_url));

        $this->actingAs($admin, 'web')
            ->from('/cms/services')
            ->put('/cms/services/' . $service->id, [
                'title_en' => 'Business Internet Plus',
                'title_zh' => '商业宽带增强版',
                'title_my' => 'စီးပွားရေးအင်တာနက်အတိုး',
                'description_en' => 'Updated business connectivity.',
                'description_zh' => '更新后的商业连接服务。',
                'description_my' => 'ပြင်ဆင်ထားသောစီးပွားရေးကွန်ယက်ဆက်သွယ်မှု။',
                'slug' => 'business-internet-plus',
                'status' => 'archived',
            ])
            ->assertRedirect('/cms/services');

        $this->assertSame('Business Internet Plus', $service->fresh()->title_en);
        $this->assertSame('archived', $service->fresh()->status->value);

        $this->actingAs($admin, 'web')
            ->delete('/cms/services/' . $service->id)
            ->assertRedirect('/cms/services');

        $this->assertSoftDeleted($service);
    }

    public function test_service_update_returns_to_its_current_page(): void
    {
        $admin = Admin::factory()->create();
        $createdAt = now()->subDays(2);
        $service = Service::factory()->create([
            'title_en' => 'Target service',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
        Service::factory()->count(15)->create([
            'created_at' => now()->subDay(),
        ]);
        $listingUrl = '/cms/services?page=2';

        $this->from($listingUrl)
            ->actingAs($admin, 'web')
            ->put('/cms/services/'.$service->id, [
                'title_en' => 'Updated target service',
                'title_zh' => 'Updated target service',
                'title_my' => 'Updated target service',
                'description_en' => 'Updated service description',
                'description_zh' => 'Updated service description',
                'description_my' => 'Updated service description',
                'slug' => $service->slug,
                'status' => 'draft',
            ])
            ->assertRedirect($listingUrl);

        $this->actingAs($admin, 'web')
            ->get($listingUrl)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('items.current_page', 2)
                    ->where('items.data.0.id', $service->id)
                    ->where('items.data.0.title_en', 'Updated target service'),
            );
    }

    public function test_category_with_news_cannot_be_deleted(): void
    {
        $admin = Admin::factory()->create();
        $category = Category::factory()->create();
        News::factory()->create(['category_id' => $category->id]);

        $this->actingAs($admin, 'web')
            ->from('/cms/categories')
            ->delete('/cms/categories/' . $category->id)
            ->assertRedirect('/cms/categories')
            ->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'deleted_at' => null]);
    }

    public function test_category_update_keeps_the_edited_record_on_its_current_page(): void
    {
        $admin = Admin::factory()->create();
        $createdAt = now()->subMinute();
        $category = Category::factory()->create([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
        Category::factory()->count(15)->create([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
        $listingUrl = '/cms/categories?page=2';

        $this->from($listingUrl)
            ->actingAs($admin, 'web')
            ->put('/cms/categories/'.$category->id, [
                'name_en' => 'Updated category name',
                'name_zh' => '更新分类名称',
                'name_my' => 'အမျိုးအစားအမည်ကို ပြင်ဆင်ပြီး',
                'slug' => 'updated-category-name',
            ])
            ->assertRedirect($listingUrl);

        $this->actingAs($admin, 'web')
            ->get($listingUrl)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('items.current_page', 2)
                    ->where('items.data.0.id', $category->id)
                    ->where('items.data.0.name_en', 'Updated category name'),
            );
    }

    public function test_category_names_must_be_unique_among_non_deleted_categories(): void
    {
        $admin = Admin::factory()->create();
        $existing = Category::factory()->create([
            'name_en' => 'Unique English',
            'name_zh' => '唯一中文',
            'name_my' => 'ထူးခြားသောမြန်မာ',
        ]);

        foreach (['name_en', 'name_zh', 'name_my'] as $field) {
            $values = [
                'name_en' => 'Another English',
                'name_zh' => '另一个中文',
                'name_my' => 'အခြားမြန်မာ',
                'slug' => 'another-' . $field,
            ];
            $values[$field] = $existing->{$field};

            $this->actingAs($admin, 'web')
                ->from('/cms/categories')
                ->post('/cms/categories', $values)
                ->assertRedirect('/cms/categories')
                ->assertSessionHasErrors($field);
        }

        $existing->delete();

        $this->actingAs($admin, 'web')
            ->post('/cms/categories', [
                'name_en' => $existing->name_en,
                'name_zh' => $existing->name_zh,
                'name_my' => $existing->name_my,
                'slug' => $existing->slug,
            ])
            ->assertRedirect('/cms/categories')
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Category::query()->where('slug', $existing->slug)->count());
    }

    public function test_admins_can_manage_contacts_and_gallery(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'web')
            ->post('/cms/contacts', ['contact_point' => '+959111111111'])
            ->assertRedirect('/cms/contacts');

        $contact = Contact::query()->firstOrFail();
        $this->actingAs($admin, 'web')
            ->from('/cms/contacts')
            ->put('/cms/contacts/' . $contact->id, ['contact_point' => 'support@cg-net.test'])
            ->assertRedirect('/cms/contacts');

        $this->actingAs($admin, 'web')
            ->post('/cms/gallery', [
                'label' => 'Office',
                'image' => $this->fakeImage('gallery.jpg'),
            ])
            ->assertRedirect('/cms/gallery');

        $this->assertDatabaseHas('contacts', ['contact_point' => 'support@cg-net.test']);
        $this->assertDatabaseCount('gallery', 1);
    }

    public function test_contact_update_returns_to_its_current_page(): void
    {
        $admin = Admin::factory()->create();
        $createdAt = now()->subDays(2);
        $contact = Contact::factory()->create([
            'contact_point' => '+959222222222',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
        Contact::factory()->count(15)->create([
            'created_at' => now()->subDay(),
        ]);
        $listingUrl = '/cms/contacts?page=2';

        $this->from($listingUrl)
            ->actingAs($admin, 'web')
            ->put('/cms/contacts/'.$contact->id, ['contact_point' => '+959333333333'])
            ->assertRedirect($listingUrl);

        $this->actingAs($admin, 'web')
            ->get($listingUrl)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('items.current_page', 2)
                    ->where('items.data.0.id', $contact->id)
                    ->where('items.data.0.contact_point', '+959333333333'),
            );
    }

    public function test_admins_can_manage_social_links_and_frontend_can_read_them(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'web')
            ->from('/cms/contacts')
            ->post('/cms/social-links', [
                'platform' => 'Facebook',
                'url' => 'https://facebook.com/cgnet',
            ])
            ->assertRedirect('/cms/contacts')
            ->assertSessionHasNoErrors();

        $socialLink = SocialLink::query()->firstOrFail();

        $this->actingAs($admin, 'web')
            ->from('/cms/contacts')
            ->put('/cms/social-links/' . $socialLink->id, [
                'platform' => 'TikTok',
                'url' => 'https://www.tiktok.com/@cgnet',
            ])
            ->assertRedirect('/cms/contacts')
            ->assertSessionHasNoErrors();

        $this->getJson('/api/web-app/social-links')
            ->assertOk()
            ->assertJsonPath('data.0.platform', 'TikTok')
            ->assertJsonPath('data.0.url', 'https://www.tiktok.com/@cgnet');

        $this->actingAs($admin, 'web')
            ->delete('/cms/social-links/' . $socialLink->id)
            ->assertRedirect('/cms/contacts');

        $this->assertSoftDeleted($socialLink);
        $this->getJson('/api/web-app/social-links')->assertJsonCount(0, 'data');
    }

    public function test_social_links_reject_non_http_urls(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'web')
            ->from('/cms/contacts')
            ->post('/cms/social-links', [
                'platform' => 'Website',
                'url' => 'javascript:alert(1)',
            ])
            ->assertRedirect('/cms/contacts')
            ->assertSessionHasErrors('url');

        $this->assertDatabaseCount('social_links', 0);
    }

    public function test_social_link_platform_names_must_be_unique_on_create_and_update(): void
    {
        $admin = Admin::factory()->create();
        $existing = SocialLink::query()->create([
            'platform' => 'Facebook',
            'url' => 'https://facebook.com/cgnet',
        ]);
        $other = SocialLink::query()->create([
            'platform' => 'TikTok',
            'url' => 'https://tiktok.com/@cgnet',
        ]);
        SocialLink::query()->create([
            'platform' => 'YouTube',
            'url' => 'https://youtube.com/@cgnet',
        ]);

        $this->actingAs($admin, 'web')
            ->from('/cms/contacts')
            ->post('/cms/social-links', [
                'platform' => 'Facebook',
                'url' => 'https://facebook.com/another',
            ])
            ->assertRedirect('/cms/contacts')
            ->assertSessionHasErrors('platform');

        foreach (['You Tube', 'youtube', 'YouTube'] as $platform) {
            $this->actingAs($admin, 'web')
                ->from('/cms/contacts')
                ->post('/cms/social-links', [
                    'platform' => $platform,
                    'url' => 'https://youtube.com/@another',
                ])
                ->assertRedirect('/cms/contacts')
                ->assertSessionHasErrors('platform');
        }

        $this->actingAs($admin, 'web')
            ->from('/cms/contacts')
            ->put('/cms/social-links/' . $other->id, [
                'platform' => 'Facebook',
                'url' => 'https://facebook.com/another',
            ])
            ->assertRedirect('/cms/contacts')
            ->assertSessionHasErrors('platform');

        $this->actingAs($admin, 'web')
            ->from('/cms/contacts')
            ->put('/cms/social-links/' . $other->id, [
                'platform' => 'You Tube',
                'url' => 'https://youtube.com/@another',
            ])
            ->assertRedirect('/cms/contacts')
            ->assertSessionHasErrors('platform');

        $this->actingAs($admin, 'web')
            ->from('/cms/contacts')
            ->put('/cms/social-links/' . $other->id, [
                'platform' => 'TikTok',
                'url' => 'https://tiktok.com/@cgnet',
            ])
            ->assertRedirect('/cms/contacts')
            ->assertSessionHasNoErrors();

        $this->assertSame('Facebook', $existing->fresh()->platform);
        $this->assertSame('TikTok', $other->fresh()->platform);
    }

    public function test_social_link_required_errors_are_translated_for_all_locales(): void
    {
        $admin = Admin::factory()->create();
        $socialLink = SocialLink::query()->create([
            'platform' => 'Facebook',
            'url' => 'https://facebook.com/cgnet',
        ]);
        $messages = [
            'en' => [
                'platform' => 'Please enter a platform or name.',
                'unique' => 'This platform or name has already been added.',
                'url' => 'Please enter a URL.',
            ],
            'my' => [
                'platform' => 'ပလက်ဖောင်း သို့မဟုတ် အမည် ထည့်ပါ။',
                'unique' => 'ဤပလက်ဖောင်း သို့မဟုတ် အမည်ကို ထည့်ပြီးဖြစ်သည်။',
                'url' => 'URL ထည့်ပါ။',
            ],
            'zh' => [
                'platform' => '请输入平台或名称。',
                'unique' => '此平台或名称已添加。',
                'url' => '请输入 URL。',
            ],
        ];

        foreach ($messages as $locale => $expected) {
            $this->withSession(['locale' => $locale])
                ->actingAs($admin, 'web')
                ->from('/cms/contacts')
                ->post('/cms/social-links', [])
                ->assertRedirect('/cms/contacts')
                ->assertSessionHasErrors([
                    'platform' => $expected['platform'],
                    'url' => $expected['url'],
                ]);

            $this->withSession(['locale' => $locale])
                ->actingAs($admin, 'web')
                ->from('/cms/contacts')
                ->post('/cms/social-links', [
                    'platform' => $socialLink->platform,
                    'url' => 'https://facebook.com/another',
                ])
                ->assertRedirect('/cms/contacts')
                ->assertSessionHasErrors([
                    'platform' => $expected['unique'],
                ]);

            $this->withSession(['locale' => $locale])
                ->actingAs($admin, 'web')
                ->from('/cms/contacts')
                ->put('/cms/social-links/' . $socialLink->id, [])
                ->assertRedirect('/cms/contacts')
                ->assertSessionHasErrors([
                    'platform' => $expected['platform'],
                    'url' => $expected['url'],
                ]);
        }
    }

    public function test_social_link_visibility_can_be_toggled_and_is_reflected_in_public_api(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'web')
            ->from('/cms/contacts')
            ->post('/cms/social-links', [
                'platform' => 'Facebook',
                'url' => 'https://facebook.com/cgnet',
            ])
            ->assertRedirect('/cms/contacts')
            ->assertSessionHasNoErrors();

        $socialLink = SocialLink::query()->firstOrFail();
        $this->assertTrue($socialLink->is_active);
        $this->getJson('/api/web-app/social-links')->assertJsonCount(1, 'data');

        $this->actingAs($admin, 'web')
            ->from('/cms/contacts')
            ->put('/cms/social-links/' . $socialLink->id, [
                'platform' => $socialLink->platform,
                'url' => $socialLink->url,
                'is_active' => false,
            ])
            ->assertRedirect('/cms/contacts')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('social_links', [
            'id' => $socialLink->id,
            'is_active' => false,
        ]);
        $this->getJson('/api/web-app/social-links')->assertJsonCount(0, 'data');

        $this->actingAs($admin, 'web')
            ->from('/cms/contacts')
            ->put('/cms/social-links/' . $socialLink->id, [
                'platform' => $socialLink->platform,
                'url' => $socialLink->url,
                'is_active' => true,
            ])
            ->assertRedirect('/cms/contacts')
            ->assertSessionHasNoErrors();

        $this->getJson('/api/web-app/social-links')->assertJsonCount(1, 'data');
    }

    public function test_gallery_update_returns_to_its_current_page(): void
    {
        $admin = Admin::factory()->create();
        $createdAt = now()->subDays(2);
        $gallery = Gallery::factory()->create([
            'label_en' => 'Target gallery',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
        Gallery::factory()->count(15)->create([
            'created_at' => now()->subDay(),
        ]);
        $listingUrl = '/cms/gallery?page=2';

        $this->from($listingUrl)
            ->actingAs($admin, 'web')
            ->put('/cms/gallery/'.$gallery->id, [
                'label_en' => 'Updated target gallery',
                'label_my' => 'Updated target gallery',
                'label_zh' => 'Updated target gallery',
            ])
            ->assertRedirect($listingUrl);

        $this->actingAs($admin, 'web')
            ->get($listingUrl)
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('items.current_page', 2)
                    ->where('items.data.0.id', $gallery->id)
                    ->where('items.data.0.label_en', 'Updated target gallery'),
            );
    }

    public function test_admins_can_bulk_delete_promotions(): void
    {
        $admin = Admin::factory()->create();
        $first = Promotion::factory()->create(['title_en' => 'First promo']);
        $second = Promotion::factory()->create(['title_en' => 'Second promo']);

        $this->actingAs($admin, 'web')
            ->from('/cms/promotions?search=promo&status=active')
            ->delete('/cms/promotions/bulk-destroy', ['ids' => [$first->id, $second->id]])
            ->assertRedirect('/cms/promotions?search=promo&status=active')
            ->assertSessionHas('success', 'common.bulk_deleted');

        $this->assertSoftDeleted($first);
        $this->assertSoftDeleted($second);
    }

    public function test_bulk_delete_skips_categories_that_have_news(): void
    {
        $admin = Admin::factory()->create();
        $inUse = Category::factory()->create();
        $unused = Category::factory()->create();
        News::factory()->create(['category_id' => $inUse->id]);

        $this->actingAs($admin, 'web')
            ->from('/cms/categories')
            ->delete('/cms/categories/bulk-destroy', ['ids' => [$inUse->id, $unused->id]])
            ->assertRedirect('/cms/categories')
            ->assertSessionHas('success', 'common.bulk_deleted')
            ->assertSessionHasErrors(['delete' => 'cms.bulk_delete_partial']);

        $this->assertDatabaseHas('categories', ['id' => $inUse->id, 'deleted_at' => null]);
        $this->assertSoftDeleted($unused);
    }

    public function test_due_push_work_is_detected_for_each_source(): void
    {
        $service = app(PushNotificationService::class);
        $this->assertFalse($service->hasDueWork());

        $schedule = PushSchedule::query()->create([
            'title_en' => 'Push EN',
            'title_zh' => 'Push ZH',
            'title_my' => 'Push MY',
            'scheduled_at' => now()->subMinute(),
            'status' => PushScheduleStatus::Pending,
        ]);
        $this->assertTrue($service->hasDueWork());

        $schedule->update(['status' => PushScheduleStatus::Sent]);
        $announcement = Announcement::factory()->create([
            'is_active' => true,
            'start_date' => now()->subHour(),
            'end_date' => now()->addHour(),
        ]);
        $this->assertTrue($service->hasDueWork());

        $announcement->update(['push_sent_at' => now()]);
        Promotion::factory()->create([
            'is_active' => true,
            'start_date' => today(),
            'end_date' => today(),
        ]);
        $this->assertTrue($service->hasDueWork());
    }

    public function test_due_push_work_ignores_future_and_inactive_records(): void
    {
        PushSchedule::query()->create([
            'title_en' => 'Future EN',
            'title_zh' => 'Future ZH',
            'title_my' => 'Future MY',
            'scheduled_at' => now()->addMinute(),
            'status' => PushScheduleStatus::Pending,
        ]);
        Announcement::factory()->upcoming()->create();
        Promotion::factory()->create([
            'is_active' => false,
            'start_date' => today(),
            'end_date' => today(),
        ]);

        $this->assertFalse(app(PushNotificationService::class)->hasDueWork());
    }

    public function test_immediate_push_records_are_not_treated_as_scheduled_work(): void
    {
        PushSchedule::query()->create([
            'title_en' => 'Immediate EN',
            'title_zh' => 'Immediate ZH',
            'title_my' => 'Immediate MY',
            'delivery_type' => PushNotificationDeliveryType::Immediate,
            'scheduled_at' => now()->subMinute(),
            'status' => PushScheduleStatus::Pending,
        ]);

        $this->assertFalse(app(PushNotificationService::class)->hasDueWork());
    }

    public function test_active_announcement_and_promotion_titles_are_pushed_once(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $user->deviceTokens()->create(['token' => 'fcm-title-push']);

        $announcement = Announcement::factory()->create([
            'type' => AnnouncementType::Announce,
            'title_en' => 'Announce EN',
            'title_zh' => 'Announce ZH',
            'title_my' => 'Announce MY',
            'content_en' => 'Announce body',
            'is_active' => true,
            'start_date' => now()->subHour(),
            'end_date' => now()->addHour(),
        ]);
        $systemAnnouncement = Announcement::factory()->create([
            'type' => AnnouncementType::System,
            'title_en' => 'System EN',
            'title_zh' => 'System ZH',
            'title_my' => 'System MY',
            'content_en' => 'System body',
            'is_active' => true,
            'start_date' => now()->subHour(),
            'end_date' => now()->addHour(),
        ]);
        Announcement::factory()
            ->inactive()
            ->create([
                'start_date' => now()->subHour(),
                'end_date' => now()->addHour(),
            ]);
        Announcement::factory()->upcoming()->create();
        Announcement::factory()->expired()->create();
        $undatedAnnouncement = Announcement::factory()->create([
            'type' => AnnouncementType::Announce,
            'content_en' => 'Undated body',
            'is_active' => true,
            'start_date' => null,
            'end_date' => null,
        ]);

        $promotion = Promotion::factory()->create([
            'title_en' => 'Promo EN',
            'title_zh' => 'Promo ZH',
            'title_my' => 'Promo MY',
            'description_en' => 'Promo body',
            'is_active' => true,
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
        ]);
        $cmsPromotion = Promotion::factory()->create([
            'title_en' => 'CMS Promo EN',
            'title_zh' => 'CMS Promo ZH',
            'title_my' => 'CMS Promo MY',
            'description_en' => 'CMS promo body',
            'is_active' => true,
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
        ]);
        Promotion::factory()->create([
            'is_active' => false,
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
        ]);
        Promotion::factory()->create([
            'is_active' => true,
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
        ]);
        Promotion::factory()->create([
            'is_active' => true,
            'start_date' => now()->subDays(3)->toDateString(),
            'end_date' => now()->subDay()->toDateString(),
        ]);

        $service = app(PushNotificationService::class);

        $this->assertSame(5, $service->processDueTitles());
        $this->assertSame(0, $service->processDueTitles());

        Notification::assertSentTo(
            $user,
            CampaignNotification::class,
            fn(CampaignNotification $notification): bool => $notification->title === 'Announce EN' &&
                $notification->body === $announcement->content_en &&
                $notification->category === 'announcement',
        );
        Notification::assertSentTo(
            $user,
            CampaignNotification::class,
            fn(CampaignNotification $notification): bool => $notification->title === 'System EN' &&
                $notification->body === $systemAnnouncement->content_en &&
                $notification->category === 'system',
        );
        Notification::assertSentTo(
            $user,
            CampaignNotification::class,
            fn(CampaignNotification $notification): bool => $notification->title === $undatedAnnouncement->title_en &&
                $notification->body === $undatedAnnouncement->content_en &&
                $notification->category === 'announcement',
        );
        Notification::assertSentTo(
            $user,
            CampaignNotification::class,
            fn(CampaignNotification $notification): bool => $notification->title === 'Promo EN' &&
                $notification->body === $promotion->description_en &&
                $notification->category === 'promotion',
        );
        Notification::assertSentTo(
            $user,
            CampaignNotification::class,
            fn(CampaignNotification $notification): bool => $notification->title === 'CMS Promo EN' &&
                $notification->body === $cmsPromotion->description_en &&
                $notification->category === 'promotion',
        );
        Notification::assertSentTimes(CampaignNotification::class, 5);

        $this->assertNotNull($announcement->fresh()->push_sent_at);
        $this->assertNotNull($systemAnnouncement->fresh()->push_sent_at);
        $this->assertNotNull($promotion->fresh()->push_sent_at);
        $this->assertNotNull($cmsPromotion->fresh()->push_sent_at);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $user->id,
            'category' => NotificationCategory::Announcement->value,
            'action_type' => 'announcement',
            'action_id' => (string) $announcement->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $user->id,
            'category' => NotificationCategory::System->value,
            'action_type' => 'announcement',
            'action_id' => (string) $systemAnnouncement->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $user->id,
            'category' => NotificationCategory::Announcement->value,
            'action_type' => 'announcement',
            'action_id' => (string) $undatedAnnouncement->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $user->id,
            'category' => NotificationCategory::Promotion->value,
            'action_type' => 'promotion',
            'action_id' => (string) $promotion->id,
        ]);
        $token = $user->createToken('campaign-notifications-test')->plainTextToken;
        $this->withToken($token, 'Bearer')
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonFragment([
                'title' => 'Announce EN',
                'body' => $announcement->content_en,
                'category' => 'announcement',
                'action_type' => 'announcement',
                'action_id' => (string) $announcement->id,
                'is_read' => false,
            ])
            ->assertJsonFragment([
                'title' => 'System EN',
                'body' => $systemAnnouncement->content_en,
                'category' => 'system',
                'action_type' => 'announcement',
                'action_id' => (string) $systemAnnouncement->id,
                'is_read' => false,
            ])
            ->assertJsonFragment([
                'title' => 'Promo EN',
                'body' => $promotion->description_en,
                'category' => 'promotion',
                'action_type' => 'promotion',
                'action_id' => (string) $promotion->id,
                'is_read' => false,
                'image_url' => $promotion->image_url,
            ]);
        $this->assertSame(3, Announcement::query()->whereNull('push_sent_at')->count());
        $this->assertSame(3, Promotion::query()->whereNull('push_sent_at')->count());
    }

    public function test_campaign_fcm_bodies_are_limited_without_truncating_inbox_content(): void
    {
        Notification::fake();

        $user = User::factory()->create(['lang' => 'en']);
        $user->deviceTokens()->create(['token' => 'fcm-long-campaign-body']);
        $longBody = str_repeat('က', 5000);
        $expectedPushBody = str_repeat('က', 300) . '...';

        $announcement = Announcement::factory()->create([
            'type' => AnnouncementType::Announce,
            'content_en' => $longBody,
            'is_active' => true,
            'start_date' => now()->subMinute(),
            'end_date' => now()->addHour(),
        ]);
        $promotion = Promotion::factory()->create([
            'description_en' => $longBody,
            'is_active' => true,
            'start_date' => today()->toDateString(),
            'end_date' => today()->toDateString(),
        ]);

        $this->assertSame(2, app(PushNotificationService::class)->processDueTitles());

        Notification::assertSentTo(
            $user,
            CampaignNotification::class,
            fn(CampaignNotification $notification): bool => $notification->actionId === (string) $announcement->id &&
                $notification->body === $expectedPushBody &&
                mb_strlen($notification->body) === 303,
        );
        Notification::assertSentTo(
            $user,
            CampaignNotification::class,
            fn(CampaignNotification $notification): bool => $notification->actionId === (string) $promotion->id &&
                $notification->body === $expectedPushBody &&
                mb_strlen($notification->body) === 303,
        );

        $this->assertSame(
            $longBody,
            \App\Models\Notification::query()
                ->where('user_id', $user->id)
                ->where('action_type', 'announcement')
                ->where('action_id', (string) $announcement->id)
                ->firstOrFail()
                ->template_data['body_en'],
        );
        $this->assertSame(
            $longBody,
            \App\Models\Notification::query()
                ->where('user_id', $user->id)
                ->where('action_type', 'promotion')
                ->where('action_id', (string) $promotion->id)
                ->firstOrFail()
                ->template_data['body_en'],
        );
    }

    public function test_campaign_pushes_respect_the_users_category_preferences(): void
    {
        Notification::fake();

        $user = User::factory()->create(['system_enabled' => false]);
        $user->deviceTokens()->create(['token' => 'fcm-category-preference']);
        $generalOptOutUser = User::factory()->create(['general_enabled' => false]);
        $generalOptOutUser->deviceTokens()->create(['token' => 'fcm-general-preference']);
        $systemAnnouncement = Announcement::factory()->create([
            'type' => AnnouncementType::System,
            'is_active' => true,
            'start_date' => now()->subHour(),
            'end_date' => now()->addHour(),
        ]);
        $announcement = Announcement::factory()->create([
            'type' => AnnouncementType::Announce,
            'is_active' => true,
            'start_date' => now()->subHour(),
            'end_date' => now()->addHour(),
        ]);

        $this->assertSame(1, app(PushNotificationService::class)->processDueTitles());

        Notification::assertSentTo($user, CampaignNotification::class, function (
            CampaignNotification $notification,
        ) use ($announcement): bool {
            return $notification->category === NotificationCategory::Announcement->value &&
                $notification->actionId === (string) $announcement->id;
        });
        Notification::assertNotSentTo($user, CampaignNotification::class, function (
            CampaignNotification $notification,
        ) use ($systemAnnouncement): bool {
            return $notification->actionId === (string) $systemAnnouncement->id;
        });
        Notification::assertSentTo($generalOptOutUser, CampaignNotification::class, function (
            CampaignNotification $notification,
        ) use ($announcement): bool {
            return $notification->category === NotificationCategory::Announcement->value &&
                $notification->actionId === (string) $announcement->id;
        });
        $this->assertDatabaseHas('notifications', [
            'user_id' => $user->id,
            'category' => NotificationCategory::System->value,
            'action_id' => (string) $systemAnnouncement->id,
            'sent_at' => null,
        ]);
        $this->assertNull($systemAnnouncement->fresh()->push_sent_at);
    }

    public function test_admin_pushes_respect_the_general_notification_preference(): void
    {
        Notification::fake();

        $enabledUser = User::factory()->create([
            'announcements_enabled' => false,
            'system_enabled' => false,
            'promotion_enabled' => false,
            'general_enabled' => true,
        ]);
        $enabledUser->deviceTokens()->create(['token' => 'fcm-general-enabled']);
        $disabledUser = User::factory()->create(['general_enabled' => false]);
        $disabledUser->deviceTokens()->create(['token' => 'fcm-general-disabled']);

        $recipients = app(PushNotificationService::class)->pushNow([
            'title_en' => 'Admin push EN',
            'title_zh' => 'Admin push ZH',
            'title_my' => 'Admin push MY',
        ]);

        $this->assertSame(1, $recipients);
        Notification::assertSentTo($enabledUser, AdminPushNotification::class);
        Notification::assertNotSentTo($disabledUser, AdminPushNotification::class);
    }

    public function test_title_push_is_not_marked_sent_when_no_device_is_registered(): void
    {
        Notification::fake();

        $announcement = Announcement::factory()->create([
            'is_active' => true,
            'start_date' => now()->subHour(),
            'end_date' => now()->addHour(),
        ]);

        $this->assertSame(0, app(PushNotificationService::class)->processDueTitles());
        $this->assertNull($announcement->fresh()->push_sent_at);
        Notification::assertNothingSent();
    }

    private function fakeImage(string $name = 'promo.jpg'): UploadedFile
    {
        // Minimal 1x1 JPEG so tests do not require the GD extension.
        $jpeg = base64_decode(
            '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAn/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAAAAX/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAGcP//EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAQUCf//EABQRAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQMBAT8Bf//EABQRAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQIBAT8Bf//Z',
        );

        return UploadedFile::fake()->createWithContent($name, $jpeg);
    }
}
