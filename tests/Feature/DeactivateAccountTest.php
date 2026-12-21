<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Enums\WalletStatus;
use App\Models\Admin;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeactivateAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_deactivation_preserves_personal_data_and_does_not_start_deletion(): void
    {
        $user = User::factory()->create([
            'name' => 'Aung Test',
            'phone' => '95922345678',
            'password' => '123456',
            'broadband_account_number' => '12345678',
        ]);
        $wallet = $this->makeWallet($user);
        $user->createToken('flutter');
        $user->deviceTokens()->create(['token' => 'device-token', 'platform' => 'android']);

        $otp = $this->actingAs($user, 'sanctum')
            ->postJson('/api/customer/deactivate/otp', ['password' => '123456'])
            ->assertAccepted()
            ->json();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/customer/deactivate', [
                'password' => '123456',
                'challenge_id' => $otp['challenge_id'],
                'code' => $otp['debug_otp'],
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Account deactivated successfully.');

        $fresh = $user->fresh();
        $this->assertSame(UserStatus::Deactivated, $fresh->status);
        $this->assertSame('Aung Test', $fresh->name);
        $this->assertSame('95922345678', $fresh->phone);
        $this->assertSame('12345678', $fresh->broadband_account_number);
        $this->assertNull($fresh->deletion_status);
        $this->assertNull($fresh->deletion_reference);
        $this->assertFalse($fresh->trashed());
        $this->assertSame(WalletStatus::Active, $wallet->fresh()->status);
        $this->assertSame(1500.0, (float) $wallet->fresh()->balance);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('device_tokens', 0);
    }

    public function test_deactivated_account_can_be_reactivated_by_an_admin(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create([
            'password' => '123456',
            'name' => 'Aung Test',
            'phone' => '95922345678',
        ]);
        $user->createToken('flutter');

        $otp = $this->actingAs($user, 'sanctum')
            ->postJson('/api/customer/deactivate/otp', ['password' => '123456'])
            ->assertAccepted()
            ->json();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/customer/deactivate', [
                'password' => '123456',
                'challenge_id' => $otp['challenge_id'],
                'code' => $otp['debug_otp'],
            ])
            ->assertOk();

        $this->assertSame(UserStatus::Deactivated, $user->fresh()->status);

        $this->actingAs($admin, 'web')
            ->patch('/customers/'.$user->id.'/status', ['status' => 'active'])
            ->assertRedirect();

        $reactivated = $user->fresh();
        $this->assertSame(UserStatus::Active, $reactivated->status);
        $this->assertSame('Aung Test', $reactivated->name);
        $this->assertSame('95922345678', $reactivated->phone);
        $this->assertNull($reactivated->deletion_status);
    }

    public function test_deactivation_requires_otp_and_does_not_delete_on_invalid_code(): void
    {
        $user = User::factory()->create([
            'password' => '123456',
            'phone' => '95922345678',
            'name' => 'Aung Test',
        ]);
        $user->createToken('flutter');

        $otp = $this->actingAs($user, 'sanctum')
            ->postJson('/api/customer/deactivate/otp', ['password' => '123456'])
            ->assertAccepted()
            ->json();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/customer/deactivate', [
                'password' => '123456',
                'challenge_id' => $otp['challenge_id'],
                'code' => '000000',
            ])
            ->assertUnprocessable();

        $fresh = $user->fresh();
        $this->assertSame(UserStatus::Active, $fresh->status);
        $this->assertSame('Aung Test', $fresh->name);
        $this->assertNull($fresh->deletion_status);
    }

    public function test_deactivated_user_is_not_treated_as_deleted_on_login(): void
    {
        $user = User::factory()->create([
            'phone' => '95922345678',
            'password' => '123456',
            'status' => UserStatus::Deactivated,
        ]);

        $this->postJson('/api/auth/session/check', [
            'phone' => $user->phone,
            'device_id' => 'login-device',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'MSG-USER-003');

        $this->assertSame(UserStatus::Deactivated, $user->fresh()->status);
        $this->assertNotSame(UserStatus::Deleted, $user->fresh()->status);
        $this->assertNull($user->fresh()->deletion_status);
    }

    public function test_delete_endpoint_does_not_use_the_deactivation_workflow(): void
    {
        $user = User::factory()->create([
            'password' => '123456',
            'phone' => '95922345678',
            'name' => 'Aung Test',
        ]);
        $token = $user->createToken('flutter')->plainTextToken;

        $otp = $this->withToken($token)
            ->postJson('/api/customer/delete/otp', ['password' => '123456'])
            ->assertAccepted()
            ->json();

        $this->withToken($token)
            ->postJson('/api/customer/delete', [
                'password' => '123456',
                'challenge_id' => $otp['challenge_id'],
                'code' => $otp['debug_otp'],
                'confirm' => true,
            ])
            ->assertOk()
            ->assertJsonPath('code', 'MSG-USER-006');

        $deleted = User::withTrashed()->findOrFail($user->id);
        $this->assertSame(UserStatus::Deleted, $deleted->status);
        $this->assertNotSame(UserStatus::Deactivated, $deleted->status);
        $this->assertNotSame('Aung Test', $deleted->name);
        $this->assertNotSame('95922345678', $deleted->phone);
        $this->assertNotNull($deleted->deletion_status);
    }

    private function makeWallet(User $user): Wallet
    {
        return $user->wallet()->create([
            'balance' => 1500,
            'status' => WalletStatus::Active,
            'version' => 1,
        ]);
    }
}
