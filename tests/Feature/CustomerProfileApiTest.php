<?php

namespace Tests\Feature;

use App\Models\CgNetProduct;
use App\Models\CustomerPackage;
use App\Models\Network;
use App\Models\Package;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomerProfileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_profile_api_requires_authentication(): void
    {
        $this->getJson('/api/customer/profile')->assertUnauthorized();
    }

    public function test_customer_can_submit_delete_account_request_without_changing_their_account(): void
    {
        $user = User::factory()->create(['status' => 'active']);

        $this->withToken($user->createToken('delete-account')->plainTextToken)
            ->postJson('/api/delete-account', ['reason' => 'No longer needed'])
            ->assertOk()
            ->assertJsonPath('message', 'Delete account request submitted successfully.');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'status' => 'active',
        ]);
    }

    public function test_customer_profile_returns_broadband_account_details(): void
    {
        $user = User::factory()->create([
            'service_type' => 'CG Router',
            'broadband_account_number' => '12345678',
        ]);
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
        ]);

        config([
            'services.cg_api.url' => 'https://provider.test/WalletApp/ServerCommand',
            'services.cg_api.client_id' => 'profile-client',
            'services.cg_api.client_secret' => 'profile-secret',
        ]);

        Http::fake([
            'provider.test/WalletApp/ServerCommand/GetTokenAPI*' => Http::response([
                'ErrCode' => 0,
                'token' => 'profile-test-token',
            ]),
            'provider.test/WalletApp/ServerCommand/AccountInfoAPI*' => Http::response([
                'ErrCode' => 0,
                'Data' => [
                    'account' => '12345678',
                    'name' => 'Profile Customer',
                    'mobile' => '95912345678',
                    'productID' => 'cg-product-1',
                    'productName' => 'Provider package',
                    'productLine' => 'CG',
                ],
            ]),
        ]);

        $response = $this->withToken($user->createToken('profile')->plainTextToken)->getJson('/api/customer/profile');

        $response->assertOk();

        $response->assertJsonPath('data.account.account', '12345678');
        $response->assertJsonPath('data.account.name', 'Profile Customer');
        $response->assertJsonPath('data.account.mobile', '95912345678');
        $response->assertJsonPath('data.account.productID', 'cg-product-1');
        $response->assertJsonPath('data.account.productName', 'Provider package');
        $response->assertJsonPath('data.account.productLine', 'CG');
        $response->assertJsonPath('data.account.productNameEn', 'Customized package');
        $response->assertJsonPath('data.account.productNameMy', 'Customized package MY');
        $response->assertJsonPath('data.account.productNameZh', '自定义套餐');
        $response->assertJsonPath('data.account.productLineEn', 'Customized line');
        $response->assertJsonPath('data.account.productLineMy', 'Customized line MY');
        $response->assertJsonPath('data.account.productLineZh', '自定义线路');

        $response->assertJsonPath('data.broadbandAccount.account_number', '12345678');
        $response->assertJsonPath('data.broadbandAccount.service_type', 'CG Router');

        Http::assertSentCount(2);
        Http::assertSent(
            fn(Request $request): bool => str_ends_with(
                (string) parse_url($request->url(), PHP_URL_PATH),
                '/AccountInfoAPI',
            ) && $request['ServiceType'] === 'CG',
        );
    }

    public function test_customer_profile_succeeds_when_account_number_has_an_unsupported_prefix(): void
    {
        $user = User::factory()->create(['broadband_account_number' => 'C12345678']);
        Http::fake();

        $this->withToken($user->createToken('profile')->plainTextToken)
            ->getJson('/api/customer/profile')
            ->assertOk()
            ->assertJsonPath('data.broadbandAccount.account_number', 'C12345678')
            ->assertJsonPath('data.broadbandAccount.service_type', null);

        Http::assertNothingSent();
    }

    public function test_customer_profile_succeeds_when_broadband_account_lookup_fails(): void
    {
        $user = User::factory()->create([
            'service_type' => 'CG',
            'broadband_account_number' => 'CG12345678',
        ]);
        config([
            'services.cg_api.url' => 'https://provider.test/WalletApp/ServerCommand',
            'services.cg_api.client_id' => 'profile-client',
            'services.cg_api.client_secret' => 'profile-secret',
        ]);
        Http::fake([
            'provider.test/WalletApp/ServerCommand/GetTokenAPI*' => Http::response([
                'ErrCode' => 0,
                'token' => 'profile-test-token',
            ]),
            'provider.test/WalletApp/ServerCommand/AccountInfoAPI*' => Http::response([
                'ErrCode' => 1,
                'Message' => 'Account lookup failed',
            ]),
        ]);

        $this->withToken($user->createToken('profile')->plainTextToken)
            ->getJson('/api/customer/profile')
            ->assertOk()
            ->assertJsonPath('data.account', null)
            ->assertJsonPath('data.broadbandAccount.account_number', 'CG12345678')
            ->assertJsonPath('data.broadbandAccount.service_type', 'CG');
    }

    public function test_customer_can_switch_and_retrieve_their_saved_language(): void
    {
        $user = User::factory()->create(['lang' => 'en']);
        $token = $user->createToken('language')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/customer/language', ['lang' => 'my'])
            ->assertOk()
            ->assertJsonPath('data.lang', 'my');

        $this->assertSame('my', $user->fresh()->lang);

        $this->withToken($token)->getJson('/api/customer/profile')->assertOk()->assertJsonPath('data.user.lang', 'my');
    }

    public function test_customer_language_switch_requires_authentication_and_supported_language(): void
    {
        $this->patchJson('/api/customer/language', ['lang' => 'zh'])->assertUnauthorized();

        $user = User::factory()->create(['lang' => 'en']);
        $token = $user->createToken('language')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/customer/language', ['lang' => 'fr'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('lang');

        $this->assertSame('en', $user->fresh()->lang);
    }

    public function test_notification_preferences_default_to_true_and_are_returned_in_the_profile(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('notification-preferences')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/customer/profile')
            ->assertOk()
            ->assertJsonPath('data.user.announcements_notifications', true)
            ->assertJsonPath('data.user.system_notifications', true)
            ->assertJsonPath('data.user.promotion_notifications', true)
            ->assertJsonPath('data.user.general_notifications', true);
    }

    public function test_customer_can_fetch_all_four_notification_preferences(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('notification-preferences')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/customer/notification-preferences')
            ->assertOk()
            ->assertJsonPath('announcements_enabled', true)
            ->assertJsonPath('system_enabled', true)
            ->assertJsonPath('promotion_enabled', true)
            ->assertJsonPath('general_enabled', true)
            ->assertJsonPath('data.announcements_notifications', true)
            ->assertJsonPath('data.system_notifications', true)
            ->assertJsonPath('data.promotion_notifications', true)
            ->assertJsonPath('data.general_notifications', true);
    }

    public function test_customer_can_update_notification_preferences_partially(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('notification-preferences')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/customer/notification-preferences', [
                'announcements_enabled' => false,
                'general_enabled' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.announcements_notifications', false)
            ->assertJsonPath('data.system_notifications', true)
            ->assertJsonPath('data.promotion_notifications', true)
            ->assertJsonPath('data.general_notifications', false);

        $this->assertFalse($user->fresh()->announcements_enabled);
        $this->assertFalse($user->fresh()->general_enabled);

        $this->withToken($token)
            ->getJson('/api/customer/profile')
            ->assertOk()
            ->assertJsonPath('data.user.announcements_notifications', false)
            ->assertJsonPath('data.user.general_notifications', false);
    }

    public function test_customer_can_update_notification_preferences_with_legacy_keys(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('notification-preferences')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/customer/notification-preferences', ['general_notifications' => false])
            ->assertOk()
            ->assertJsonPath('data.general_notifications', false);

        $this->assertFalse($user->fresh()->general_enabled);
    }

    public function test_notification_preferences_require_authentication_and_boolean_values(): void
    {
        $this->patchJson('/api/customer/notification-preferences', [
            'general_notifications' => false,
        ])->assertUnauthorized();

        $user = User::factory()->create();
        $this->withToken($user->createToken('notification-preferences')->plainTextToken)
            ->patchJson('/api/customer/notification-preferences', ['general_notifications' => 'off'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('general_enabled');

        $this->assertTrue($user->fresh()->general_enabled);
    }

    public function test_customer_can_update_only_their_name_from_the_profile_api(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'phone' => '95912345678',
        ]);
        $token = $user->createToken('profile')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/customer/profile', [
                'name' => '  X  ',
                'phone' => '95987654321',
                'status' => 'suspended',
            ])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.name', 'X')
            ->assertJsonPath('data.user.phone', '95912345678')
            ->assertJsonPath('data.user.status', 'active');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'X',
            'phone' => '95912345678',
            'status' => 'active',
        ]);
    }

    public function test_customer_profile_name_update_requires_a_valid_name(): void
    {
        $user = User::factory()->create(['name' => 'Original Name']);

        $this->withToken($user->createToken('profile')->plainTextToken)
            ->patchJson('/api/customer/profile', ['name' => '  '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Original Name',
        ]);
    }

    public function test_customer_can_get_their_profile_balance_broadband_and_active_packages(): void
    {
        $user = User::factory()->create([
            'phone' => '95912345678',
            'service_type' => 'CG',
            'broadband_account_number' => '12345678',
        ]);
        Wallet::factory()->create(['user_id' => $user->id, 'balance' => 12500]);
        $package = Package::factory()->create(['network_id' => Network::factory()->create()->id]);
        CustomerPackage::factory()->create([
            'user_id' => $user->id,
            'package_id' => $package->id,
            'username' => 'cg-user-456',
            'password' => 'another-package-secret',
            'starts_at' => now()->subDays(2),
            'expires_at' => now()->addMonths(2),
        ]);
        $customerPackage = CustomerPackage::factory()->create([
            'user_id' => $user->id,
            'package_id' => $package->id,
            'username' => 'cg-user-123',
            'password' => 'package-secret',
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addMonth(),
        ]);
        CustomerPackage::factory()
            ->expired()
            ->create([
                'user_id' => $user->id,
                'package_id' => $package->id,
            ]);

        Http::fake([
            'provider.test/WalletApp/ServerCommand/GetTokenAPI*' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'token' => 'profile-test-token',
            ]),
            'provider.test/WalletApp/ServerCommand/AccountInfoAPI*' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'Data' => ['account' => '12345678', 'name' => 'Profile Customer'],
            ]),
        ]);
        config([
            'services.cg_api.url' => 'https://provider.test/WalletApp/ServerCommand',
            'services.cg_api.client_id' => 'profile-client',
            'services.cg_api.client_secret' => 'profile-secret',
        ]);

        $response = $this->withToken($user->createToken('profile')->plainTextToken)
            ->getJson('/api/customer/profile')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.name', $user->name)
            ->assertJsonPath('data.user.phone', '95912345678')
            ->assertJsonPath('data.user.broadband_account_number', '12345678')
            ->assertJsonPath('data.account.account', '12345678')
            ->assertJsonPath('data.account.name', 'Profile Customer')
            ->assertJsonPath('data.broadbandAccount.account_number', '12345678')
            ->assertJsonPath('data.broadbandAccount.service_type', 'CG')
            ->assertJsonPath('data.wallet.balance', '12500.00')
            ->assertJsonCount(2, 'data.packages')
            ->assertJsonPath('data.packages.0.id', $customerPackage->id)
            ->assertJsonPath('data.packages.0.details.network_name.en', $package->network->name_en)
            ->assertJsonPath('data.packages.0.details.network_name.zh', $package->network->name_zh)
            ->assertJsonPath('data.packages.0.details.network_name.my', $package->network->name_my)
            ->assertJsonPath('data.packages.0.details.speed.mbps', $package->speed->mbps)
            ->assertJsonPath('data.packages.0.details.term.months', $package->term->months)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Pragma', 'no-cache');
        $response->assertJsonMissingPath('data.user.password');
        $response->assertJsonMissingPath('data.wallet.user');
        $response->assertJsonMissingPath('data.account.customer_name');
        $response->assertJsonMissingPath('data.packages.0.username');
        $response->assertJsonMissingPath('data.packages.0.password');
        Http::assertSentCount(2);
    }

    public function test_customer_profile_does_not_return_another_customers_package_credentials(): void
    {
        $user = User::factory()->create(['broadband_account_number' => 'CG12345678']);
        $otherUser = User::factory()->create();
        $otherPackage = Package::factory()->create(['network_id' => Network::factory()->create()->id]);
        $foreignCustomerPackage = CustomerPackage::factory()->create([
            'user_id' => $otherUser->id,
            'package_id' => $otherPackage->id,
            'username' => 'foreign-user',
            'password' => 'foreign-secret',
            'expires_at' => now()->addMonth(),
        ]);

        Http::fake([
            'provider.test/WalletApp/ServerCommand/GetTokenAPI*' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'token' => 'profile-test-token',
            ]),
            'provider.test/WalletApp/ServerCommand/AccountInfoAPI*' => Http::response([
                'ErrCode' => 0,
                'Message' => 'ok',
                'Data' => ['account' => '12345678', 'customer_name' => 'Profile Customer'],
            ]),
        ]);
        config([
            'services.cg_api.url' => 'https://provider.test/WalletApp/ServerCommand',
            'services.cg_api.client_id' => 'profile-client',
            'services.cg_api.client_secret' => 'profile-secret',
        ]);

        $response = $this->withToken($user->createToken('profile')->plainTextToken)
            ->getJson('/api/customer/profile')
            ->assertOk()
            ->assertJsonPath('data.packages', []);

        $this->assertStringNotContainsString('foreign-secret', $response->getContent());
        $this->assertStringNotContainsString('foreign-user', $response->getContent());
    }

    public function test_customer_lists_only_their_active_package_ids(): void
    {
        $user = User::factory()->create();
        $own = CustomerPackage::factory()->create([
            'user_id' => $user->id,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addMonth(),
        ]);
        CustomerPackage::factory()->create([
            'expires_at' => now()->addMonth(),
        ]);
        CustomerPackage::factory()->expired()->create(['user_id' => $user->id]);

        $this->withToken($user->createToken('packages')->plainTextToken)
            ->getJson('/api/customer/packages')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id);
    }

    public function test_customer_profile_api_is_rate_limited_per_authenticated_user(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('profile')->plainTextToken;

        for ($request = 0; $request < 60; $request++) {
            $this->withToken($token)->getJson('/api/customer/profile')->assertOk();
        }

        $this->withToken($token)->getJson('/api/customer/profile')->assertTooManyRequests();
    }
}
