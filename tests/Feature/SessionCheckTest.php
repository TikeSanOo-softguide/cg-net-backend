<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\User;
use App\Models\UserLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SessionCheckTest extends TestCase
{
    use RefreshDatabase;

    private const DEVICE_ID = 'current-device-id';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_it_shows_an_alert_when_the_user_has_an_active_session_token(): void
    {
        $user = User::factory()->create(['phone' => '95922345678']);
        $token = $user->createToken('session-check')->accessToken;
        $token->forceFill(['expires_at' => now()->addHour()])->save();

        $this->postJson('/api/auth/session/check', [
            'phone' => '+95922345678',
            'device_id' => self::DEVICE_ID,
        ])
            ->assertOk()
            ->assertExactJson([
                'code' => 'MSG-AUTH-012',
                'level' => 'warning',
                'message' => 'This account is already signed in on another device.',
                'show_alert' => true,
                'device_name' => null,
            ]);
    }

    public function test_it_names_the_phone_that_already_has_the_session(): void
    {
        $user = User::factory()->create(['phone' => '95922345678']);
        $token = $user->createToken('session-check')->accessToken;
        $token->forceFill(['expires_at' => now()->addHour()])->save();
        UserLog::query()->create([
            'user_id' => $user->id,
            'event' => 'login_success',
            'metadata' => [
                'device_name' => 'Samsung SM-A155F',
                'device_id' => '8f3c1b2a-4d5e-4f60-8a71-223344556677',
            ],
        ]);

        $this->postJson('/api/auth/session/check', [
            'phone' => '+95922345678',
            'device_id' => 'another-device-id',
        ])
            ->assertForbidden()
            ->assertExactJson([
                'code' => 'MSG-AUTH-012',
                'level' => 'warning',
                'message' => 'This account is already signed in on another device.',
                'show_alert' => true,
                'device_name' => 'Samsung SM-A155F',
            ]);
    }

    public function test_it_does_not_show_an_alert_for_a_device_token_without_an_active_session(): void
    {
        $user = User::factory()->create(['phone' => '95922345678']);
        $user->deviceTokens()->create(['token' => 'registered-device-token']);

        $this->postJson('/api/auth/session/check', [
            'phone' => '95922345678',
            'device_id' => self::DEVICE_ID,
        ])
            ->assertOk()
            ->assertJsonPath('show_alert', false);
    }

    public function test_it_does_not_show_an_alert_for_an_expired_session_token(): void
    {
        $user = User::factory()->create(['phone' => '95922345678']);
        $token = $user->createToken('session-check')->accessToken;
        $token->forceFill(['expires_at' => now()->subSecond()])->save();

        $this->postJson('/api/auth/session/check', [
            'phone' => '95922345678',
            'device_id' => self::DEVICE_ID,
        ])
            ->assertOk()
            ->assertJsonPath('show_alert', false);
    }

    public function test_a_stale_device_binding_without_an_active_token_does_not_block_another_device(): void
    {
        $user = User::factory()->create(['phone' => '95922345678']);
        UserLog::query()->create([
            'user_id' => $user->id,
            'event' => 'login_success',
            'metadata' => ['device_id' => 'previous-device-id'],
        ]);

        $this->postJson('/api/auth/session/check', [
            'phone' => '95922345678',
            'device_id' => self::DEVICE_ID,
        ])
            ->assertOk()
            ->assertJsonPath('show_alert', false);
    }

    public function test_it_does_not_show_an_alert_without_a_user(): void
    {
        $this->postJson('/api/auth/session/check', [
            'phone' => '95922345679',
            'device_id' => self::DEVICE_ID,
        ])
            ->assertOk()
            ->assertExactJson([
                'show_alert' => false,
                'device_name' => null,
            ]);
    }

    public function test_it_returns_the_deactivated_account_code(): void
    {
        User::factory()->create([
            'phone' => '95922345678',
            'status' => UserStatus::Deactivated,
        ]);

        $this->postJson('/api/auth/session/check', [
            'phone' => '95922345678',
            'device_id' => self::DEVICE_ID,
        ])
            ->assertForbidden()
            ->assertExactJson([
                'code' => 'MSG-USER-003',
                'level' => 'success',
                'message' => 'Account deactivated successfully.',
                'show_alert' => false,
                'device_name' => null,
            ]);
    }

    public function test_it_returns_the_suspended_account_code(): void
    {
        User::factory()->create([
            'phone' => '95922345678',
            'status' => UserStatus::Suspended,
        ]);

        $this->postJson('/api/auth/session/check', [
            'phone' => '95922345678',
            'device_id' => self::DEVICE_ID,
        ])
            ->assertForbidden()
            ->assertExactJson([
                'code' => 'MSG-USER-004',
                'level' => 'error',
                'message' => 'Account suspended successfully.',
                'show_alert' => false,
                'device_name' => null,
            ]);
    }

    public function test_it_validates_the_phone_number(): void
    {
        $this->postJson('/api/auth/session/check', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phone');

        $this->postJson('/api/auth/session/check', ['phone' => '95922345678'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('device_id');

        $this->postJson('/api/auth/session/check', ['phone' => 'not-a-phone'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phone');
    }

    public function test_it_rate_limits_session_checks(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/auth/session/check', [
                'phone' => '95922345678',
                'device_id' => self::DEVICE_ID,
            ])->assertOk();
        }

        $this->postJson('/api/auth/session/check', [
            'phone' => '95922345678',
            'device_id' => self::DEVICE_ID,
        ])
            ->assertTooManyRequests();
    }

    public function test_it_does_not_alert_when_the_current_device_matches_the_latest_login_log(): void
    {
        $user = User::factory()->create(['phone' => '95922345678']);
        $token = $user->createToken('session-check')->accessToken;
        $token->forceFill(['expires_at' => now()->addHour()])->save();
        UserLog::query()->create([
            'user_id' => $user->id,
            'event' => 'login_success',
            'metadata' => ['device_id' => self::DEVICE_ID],
        ]);

        $this->postJson('/api/auth/session/check', [
            'phone' => '95922345678',
            'device_id' => self::DEVICE_ID,
        ])
            ->assertOk()
            ->assertJsonPath('show_alert', false);
    }

    public function test_logout_log_releases_the_previous_device_binding(): void
    {
        $user = User::factory()->create(['phone' => '95922345678']);
        UserLog::query()->create([
            'user_id' => $user->id,
            'event' => 'login_success',
            'metadata' => ['device_id' => 'previous-device-id'],
        ]);
        UserLog::query()->create([
            'user_id' => $user->id,
            'event' => 'logout',
            'metadata' => [],
        ]);

        $this->postJson('/api/auth/session/check', [
            'phone' => '95922345678',
            'device_id' => self::DEVICE_ID,
        ])
            ->assertOk()
            ->assertJsonPath('show_alert', false);
    }
}
