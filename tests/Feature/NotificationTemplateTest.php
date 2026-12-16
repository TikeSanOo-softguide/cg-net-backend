<?php

namespace Tests\Feature;

use App\Enums\BillPaymentNotificationEvent;
use App\Enums\NotificationTemplateType;
use App\Enums\PackageOrderNotificationEvent;
use App\Models\Admin;
use App\Models\Notification;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Notifications\InternetBillPaymentStatusNotification;
use App\Notifications\PackageOrderStatusNotification;
use App\Notifications\ServiceRequestStatusNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class NotificationTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\NotificationTemplateSeeder::class);
    }

    public function test_payment_templates_are_seeded_idempotently_without_overwriting_edits(): void
    {
        $this->assertDatabaseHas('notification_templates', [
            'type' => NotificationTemplateType::BillAlert->value,
        ]);

        $this->seed(\Database\Seeders\NotificationTemplateSeeder::class);

        $template = NotificationTemplate::query()
            ->where('type', NotificationTemplateType::FtthBillPaymentCompleted->value)
            ->firstOrFail();
        $template->update(['title_en' => 'Custom payment title']);

        $this->seed(\Database\Seeders\NotificationTemplateSeeder::class);

        $this->assertSame('Custom payment title', $template->fresh()->title_en);
        $this->assertDatabaseHas('notification_templates', [
            'type' => NotificationTemplateType::FtthBillPaymentProcessing->value,
        ]);
        $this->assertDatabaseHas('notification_templates', [
            'type' => NotificationTemplateType::FtthBillPaymentRefunded->value,
        ]);
    }

    public function test_service_request_status_templates_are_seeded_and_used_for_notifications(): void
    {
        $templateTypes = [
            NotificationTemplateType::FailureReportApproved,
            NotificationTemplateType::RelocationApproved,
            NotificationTemplateType::ChangePasswordApproved,
            NotificationTemplateType::ChangePlanApproved,
        ];

        foreach ($templateTypes as $type) {
            $this->assertDatabaseHas('notification_templates', ['type' => $type->value]);
        }

        $template = NotificationTemplate::query()
            ->where('type', NotificationTemplateType::RelocationApproved->value)
            ->firstOrFail();
        $template->update([
            'title_zh' => '移机审核通过',
            'description_zh' => '申请 {ticket_number} 审核通过。',
        ]);
        $notification = new ServiceRequestStatusNotification(
            type: 'relocation',
            requestId: 7,
            ticketNumber: 'REL-007',
            status: 'approved',
        );

        $this->assertSame(
            ['title' => '移机审核通过', 'description' => '申请 REL-007 审核通过。'],
            $notification->content('zh'),
        );
    }

    public function test_bill_alert_template_uses_endtime_in_all_supported_languages(): void
    {
        $template = NotificationTemplate::query()
            ->where('type', NotificationTemplateType::BillAlert->value)
            ->firstOrFail();
        $templateData = [
            'account_number' => '1234',
            'endtime' => '2026-11-20 17:30',
        ];

        $this->assertSame(
            "Account 1234 expires at November 20, 2026 5:30 PM.\nRecharge to stay connected.",
            $template->render('en', $templateData)['description'],
        );
        $this->assertSame(
            "အကောင့် 1234 သည် November 20, 2026 5:30 PM တွင် သက်တမ်းကုန်ဆုံးပါတော့မည်။\nဆက်လက်အသုံးပြုရန် သက်တမ်းတိုးပါ။",
            $template->render('my', $templateData)['description'],
        );
        $this->assertSame(
            "账户 1234 将于 November 20, 2026 5:30 PM 到期。\n请及时充值以保持连接。",
            $template->render('zh', $templateData)['description'],
        );
        $templateData['endtime'] = '2026-11-20 17:30:15';
        $this->assertSame(
            "Account 1234 expires at November 20, 2026 5:30 PM.\nRecharge to stay connected.",
            $template->render('en', $templateData)['description'],
        );
    }

    public function test_seeder_does_not_overwrite_existing_bill_alert_edits(): void
    {
        $template = NotificationTemplate::query()
            ->where('type', NotificationTemplateType::BillAlert->value)
            ->firstOrFail();
        $template->update([
            'description_en' => 'Custom English description.',
            'description_my' => 'Custom Myanmar description.',
            'description_zh' => 'Custom Chinese description.',
        ]);

        $this->seed(\Database\Seeders\NotificationTemplateSeeder::class);

        $template->refresh();
        $this->assertSame('Custom English description.', $template->description_en);
        $this->assertSame('Custom Myanmar description.', $template->description_my);
        $this->assertSame('Custom Chinese description.', $template->description_zh);
    }

    public function test_admin_can_update_the_bill_alert_template_in_all_supported_languages(): void
    {
        $admin = Admin::factory()->create();
        $permission = Permission::findOrCreate('notifications.view', 'web');
        $updatePermission = Permission::findOrCreate('notifications.update', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = Role::findOrCreate('Notification Template Editor', 'web');
        $role->givePermissionTo([$permission, $updatePermission]);
        $admin->assignRole($role);
        $template = NotificationTemplate::query()
            ->where('type', NotificationTemplateType::BillAlert->value)
            ->firstOrFail();
        $this->assertSame(NotificationTemplateType::BillAlert, $template->type);

        $this->actingAs($admin, 'web')
            ->get('/notifications/templates')
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->component('Notification/Templates/Index')
                    ->where('templates.0.type', 'bill_alert'),
            );

        $this->actingAs($admin, 'web')
            ->put("/notifications/templates/{$template->id}", [
                'title_en' => 'Bill due',
                'title_my' => 'ဘေလ်ကျသင့်ပြီ',
                'title_zh' => '账单到期',
                'description_en' => 'Pay account {account_number} by {endtime}.',
                'description_my' => '{account_number} အကောင့်ကို {endtime} မတိုင်မီ ပေးချေပါ။',
                'description_zh' => '请在 {endtime} 前支付账户 {account_number}。',
            ])
            ->assertRedirect(route('notifications.templates.index'))
            ->assertSessionHas('success', 'notification.template.updated');

        $this->assertSame(
            'Pay account 1234 by tomorrow.',
            $template->fresh()->render('en', ['account_number' => '1234', 'endtime' => 'tomorrow'])['description'],
        );
    }

    public function test_template_descriptions_are_limited_to_300_characters(): void
    {
        $admin = Admin::factory()->create();
        $permission = Permission::findOrCreate('notifications.update', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = Role::findOrCreate('Notification Template Editor', 'web');
        $role->givePermissionTo($permission);
        $admin->assignRole($role);

        $template = NotificationTemplate::query()
            ->where('type', NotificationTemplateType::BillAlert->value)
            ->firstOrFail();
        $payload = [
            'title_en' => 'Bill due',
            'title_my' => 'ဘေလ်ကျသင့်ပြီ',
            'title_zh' => '账单到期',
            'description_en' => str_repeat('a', 300),
            'description_my' => str_repeat('က', 300),
            'description_zh' => str_repeat('字', 300),
        ];

        $this->actingAs($admin, 'web')
            ->put("/notifications/templates/{$template->id}", $payload)
            ->assertRedirect(route('notifications.templates.index'));

        $this->assertSame(str_repeat('a', 300), $template->fresh()->description_en);

        $payload['description_en'] .= 'a';
        $this->actingAs($admin, 'web')
            ->put("/notifications/templates/{$template->id}", $payload)
            ->assertSessionHasErrors(['description_en']);
    }

    public function test_template_view_and_update_permissions_are_enforced_through_roles(): void
    {
        $viewPermission = Permission::findOrCreate('notifications.view', 'web');
        $updatePermission = Permission::findOrCreate('notifications.update', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $viewRole = Role::findOrCreate('Notification Template Viewer', 'web');
        $viewRole->syncPermissions([$viewPermission]);
        $viewer = Admin::factory()->create();
        $viewer->assignRole($viewRole);

        $this->actingAs($viewer, 'web')->get('/notifications/templates')->assertOk()->assertInertia(
            fn(Assert $page) => $page
                ->component('Notification/Templates/Index')
                ->where('templates.0.type', 'bill_alert')
                ->where('auth.permissions', [$viewPermission->name]),
        );

        $template = NotificationTemplate::query()
            ->where('type', NotificationTemplateType::BillAlert->value)
            ->firstOrFail();
        $this->actingAs($viewer, 'web')
            ->put("/notifications/templates/{$template->id}", [
                'title_en' => 'Bill due',
                'title_my' => 'ဘေလ်ကျသင့်ပြီ',
                'title_zh' => '账单到期',
                'description_en' => 'Pay account {account_number} by {endtime}.',
                'description_my' => '{account_number} အကောင့်ကို {endtime} မတိုင်မီ ပေးချေပါ။',
                'description_zh' => '请在 {endtime} 前支付账户 {account_number}。',
            ])
            ->assertForbidden();

        $updateRole = Role::findOrCreate('Notification Template Updater', 'web');
        $updateRole->syncPermissions([$updatePermission]);
        $updater = Admin::factory()->create();
        $updater->assignRole($updateRole);

        $this->actingAs($updater, 'web')->get('/notifications/templates')->assertOk()->assertInertia(
            fn(Assert $page) => $page
                ->component('Notification/Templates/Index')
                ->where('templates.0.type', 'bill_alert')
                ->where('auth.permissions', [$updatePermission->name]),
        );

        $this->actingAs($updater, 'web')
            ->put("/notifications/templates/{$template->id}", [
                'title_en' => 'Updated bill due',
                'title_my' => 'ဘေလ်ကျသင့်ပြီ',
                'title_zh' => '账单到期',
                'description_en' => 'Pay account {account_number} by {endtime}.',
                'description_my' => '{account_number} အကောင့်ကို {endtime} မတိုင်မီ ပေးချေပါ။',
                'description_zh' => '请在 {endtime} 前支付账户 {account_number}。',
            ])
            ->assertRedirect(route('notifications.templates.index'));
    }

    public function test_bill_payment_status_notifications_render_their_language_template(): void
    {
        $user = User::factory()->create(['lang' => 'zh']);
        $template = NotificationTemplate::query()
            ->where('type', NotificationTemplateType::FtthBillPaymentCompleted->value)
            ->firstOrFail();
        $template->update([
            'title_zh' => '支付完成',
            'description_zh' => '账户 {account_number} 已支付 {amount}。',
        ]);

        $notification = new InternetBillPaymentStatusNotification(
            event: BillPaymentNotificationEvent::Completed,
            billPaymentId: 100,
            transactionNo: 'TX-100',
            amount: 1200,
            accountNumber: 'CG1234',
        );

        $this->assertSame(
            [
                'title' => '支付完成',
                'description' => '账户 CG1234 已支付 1,200 Points。',
            ],
            $notification->content($user),
        );
    }

    public function test_each_bill_payment_event_uses_its_matching_template(): void
    {
        $user = User::factory()->create(['lang' => 'en']);

        foreach (
            [
                [BillPaymentNotificationEvent::Processing, NotificationTemplateType::FtthBillPaymentProcessing],
                [BillPaymentNotificationEvent::Completed, NotificationTemplateType::FtthBillPaymentCompleted],
                [BillPaymentNotificationEvent::Refunded, NotificationTemplateType::FtthBillPaymentRefunded],
            ]
            as [$event, $templateType]
        ) {
            $notification = new InternetBillPaymentStatusNotification(
                event: $event,
                billPaymentId: 100,
                transactionNo: 'TX-100',
                amount: 1200,
                accountNumber: 'CG1234',
            );

            $this->assertSame(
                NotificationTemplate::query()->where('type', $templateType->value)->firstOrFail()->title_en,
                $notification->content($user)['title'],
            );
        }
    }

    public function test_package_order_status_notifications_use_their_language_templates(): void
    {
        $user = User::factory()->create(['lang' => 'zh']);
        $template = NotificationTemplate::query()
            ->where('type', NotificationTemplateType::PackageOrderCompleted->value)
            ->firstOrFail();
        $template->update([
            'title_zh' => '套餐购买成功',
            'description_zh' => '订单 {order_no} 的 {product_name} 已购买，金额 {amount}。',
        ]);
        $notification = new PackageOrderStatusNotification(
            event: PackageOrderNotificationEvent::Completed,
            orderId: 7,
            orderNo: 'PKG-007',
            transactionNo: 'TX-007',
            amount: '1200.00',
            productId: 'PRODUCT-7',
            productName: 'Home 100M',
        );

        $this->assertSame(
            [
                'title' => '套餐购买成功',
                'description' => '订单 PKG-007 的 Home 100M 已购买，金额 1,200 Points。',
            ],
            $notification->content($user),
        );
    }

    public function test_mobile_inbox_uses_saved_user_language_and_current_template_content(): void
    {
        $user = User::factory()->create(['lang' => 'zh']);
        $notification = Notification::factory()->create(['user_id' => $user->id]);
        $template = $notification->templateable;
        $template->update([
            'title_zh' => '互联网账户即将到期',
            'description_zh' => '账户 {account_number} 将于 {endtime} 到期，请及时充值以保持连接。',
        ]);
        $notification->update([
            'template_data' => ['account_number' => '1234', 'endtime' => '2026-10-15 16:37:39'],
        ]);

        $this->withToken($user->createToken('test')->plainTextToken, 'Bearer')
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.title', '互联网账户即将到期')
            ->assertJsonPath('data.0.body', '账户 1234 将于 October 15, 2026 4:37 PM 到期，请及时充值以保持连接。');
    }
}
