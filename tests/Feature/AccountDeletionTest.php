<?php

namespace Tests\Feature;

use App\Enums\AccountDeletionStatus;
use App\Enums\BillPaymentStatus;
use App\Enums\ChatConversationChannel;
use App\Enums\ChatConversationStatus;
use App\Enums\ChatSenderType;
use App\Enums\LedgerTransactionStatus;
use App\Enums\LedgerTransactionType;
use App\Enums\RequestStatus;
use App\Enums\UserStatus;
use App\Enums\WalletStatus;
use App\Jobs\ProcessAccountDeletionJob;
use App\Models\Admin;
use App\Models\BillPayment;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\CustomerPackage;
use App\Models\IdPhoto;
use App\Models\InstallationApplication;
use App\Models\LedgerTransaction;
use App\Models\Notification;
use App\Models\SecurityLog;
use App\Models\User;
use App\Models\UserLog;
use App\Models\Wallet;
use App\Services\Customer\AccountDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '95922345678';

    public function test_customer_can_delete_account_with_password_and_otp(): void
    {
        [$user, $token] = $this->makeCustomerWithSession();
        $wallet = $this->makeWallet($user);
        $transaction = LedgerTransaction::factory()->create([
            'wallet_id' => $wallet->id,
            'type' => LedgerTransactionType::FtthBill,
            'status' => LedgerTransactionStatus::Completed,
            'amount' => 1500,
            'ip_address' => '203.0.113.10',
            'user_agent' => 'ChenGuang/1.0',
        ]);
        $payment = BillPayment::query()->create([
            'ledger_transaction_id' => $transaction->id,
            'broadband_account_number' => '12345678',
            'status' => BillPaymentStatus::Completed,
            'snapshot' => ['account' => '12345678', 'name' => 'Aung Test'],
            'confirmed_at' => now(),
        ]);
        CustomerPackage::query()->create([
            'user_id' => $user->id,
            'username' => 'wifi-user',
            'password' => 'wifi-secret',
            'status' => 'active',
        ]);
        $application = InstallationApplication::query()->create([
            'user_id' => $user->id,
            'contact_name' => 'Aung Test',
            'contact_phone' => self::PHONE,
            'address' => 'Yangon street',
            'package_detail' => ['name' => 'Home'],
            'status' => RequestStatus::UnderReview,
            'note' => 'call me',
        ]);
        IdPhoto::query()->create([
            'installation_application_id' => $application->id,
            'image_url' => 'id-photos/missing.jpg',
        ]);
        $conversation = ChatConversation::query()->create([
            'user_id' => $user->id,
            'channel' => ChatConversationChannel::Staff,
            'status' => ChatConversationStatus::Closed,
        ]);
        $message = ChatMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => ChatSenderType::Customer,
            'message' => 'My phone is '.self::PHONE,
        ]);
        Notification::query()->create([
            'user_id' => $user->id,
            'category' => 'system',
            'is_read' => false,
        ]);
        UserLog::query()->create([
            'user_id' => $user->id,
            'event' => 'login_success',
            'ip_address' => '203.0.113.10',
            'user_agent' => 'ChenGuang/1.0',
            'metadata' => ['device_id' => 'device-1'],
        ]);
        SecurityLog::query()->create([
            'actor_type' => User::class,
            'actor_id' => $user->id,
            'event' => 'login_success',
            'ip_address' => '203.0.113.10',
            'user_agent' => 'ChenGuang/1.0',
            'metadata' => ['phone' => self::PHONE],
        ]);

        $otp = $this->withToken($token)
            ->postJson('/api/customer/delete/otp')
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
            ->assertJsonPath('code', 'MSG-USER-006')
            ->assertJsonPath('message', 'Login has been disabled. Account deletion has started.')
            ->assertJsonPath('deletion_status', 'completed');

        $deleted = User::withTrashed()->findOrFail($user->id);
        $this->assertTrue($deleted->trashed());
        $this->assertSame(UserStatus::Deleted, $deleted->status);
        $this->assertSame(AccountDeletionStatus::Completed, $deleted->deletion_status);
        $this->assertSame(AccountDeletionService::anonymizedPhone($user->id), $deleted->phone);
        $this->assertSame('Deleted user', $deleted->name);
        $this->assertNull($deleted->broadband_account_number);
        $this->assertFalse(Hash::check('123456', $deleted->password));
        $this->assertNotNull($deleted->deletion_reference);
        $this->assertNotNull($deleted->deletion_completed_at);

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('device_tokens', 0);
        $this->assertSame(WalletStatus::Frozen, $wallet->fresh()->status);
        $this->assertDatabaseHas('ledger_transactions', [
            'id' => $transaction->id,
            'amount' => 1500,
            'ip_address' => null,
            'user_agent' => null,
        ]);
        $this->assertSame('DEL-'.$user->id, $payment->fresh()->broadband_account_number);
        $this->assertSame(1500.0, (float) $transaction->fresh()->amount);
        $this->assertNull(CustomerPackage::query()->where('user_id', $user->id)->value('username'));
        $this->assertSame('Deleted user', $application->fresh()->contact_name);
        $this->assertSame('[deleted]', $application->fresh()->address);
        $this->assertDatabaseMissing('id_photos', ['installation_application_id' => $application->id]);
        $this->assertSame('[deleted]', $message->fresh()->message);
        $this->assertSoftDeleted('chat_conversations', ['id' => $conversation->id]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $user->id]);
        $this->assertNull(UserLog::query()->where('event', 'login_success')->value('ip_address'));
        $this->assertSame(['redacted' => true], UserLog::query()->where('event', 'login_success')->firstOrFail()->metadata);
        $this->assertNull(SecurityLog::query()->firstOrFail()->ip_address);
        $this->assertDatabaseHas('user_log', [
            'user_id' => $user->id,
            'event' => 'account_deletion_completed',
        ]);
        $this->assertStringNotContainsString(
            self::PHONE,
            json_encode(UserLog::query()->where('event', 'account_deletion_completed')->firstOrFail()->metadata),
        );

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/api/customer/profile')
            ->assertUnauthorized();
    }

    public function test_invalid_otp_cannot_delete_the_account(): void
    {
        [$user] = $this->makeCustomerWithSession();
        $otp = $this->requestDeleteOtp($user);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/customer/delete', [
                'password' => '123456',
                'challenge_id' => $otp['challenge_id'],
                'code' => '000000',
                'confirm' => true,
            ])
            ->assertUnprocessable();

        $this->assertSame(UserStatus::Active, $user->fresh()->status);
        $this->assertNull($user->fresh()->deletion_status);
        $this->assertSame(self::PHONE, $user->fresh()->phone);
    }

    public function test_unauthenticated_deletion_is_rejected(): void
    {
        $this->postJson('/api/customer/delete/otp')->assertUnauthorized();
        $this->postJson('/api/customer/delete', [
            'password' => '123456',
            'challenge_id' => str_repeat('a', 64),
            'code' => '123456',
            'confirm' => true,
        ])->assertUnauthorized();
    }

    public function test_duplicate_deletion_requests_are_idempotent(): void
    {
        Queue::fake();
        [$user] = $this->makeCustomerWithSession();
        $service = app(AccountDeletionService::class);

        $first = $service->queueDeletion($user);
        $second = $service->queueDeletion($user->fresh());

        $this->assertSame($first['deletion_reference'], $second['deletion_reference']);
        $this->assertSame('pending', $second['deletion_status']);
        $this->assertSame(UserStatus::Deleted, $user->fresh()->status);
        Queue::assertPushed(
            ProcessAccountDeletionJob::class,
            fn (ProcessAccountDeletionJob $job) => $job->queue === 'account-deletion',
        );
    }

    public function test_deleted_customer_cannot_log_in_or_use_protected_apis(): void
    {
        Queue::fake();
        [$user, $token] = $this->makeCustomerWithSession();
        app(AccountDeletionService::class)->queueDeletion($user);

        $this->postJson('/api/auth/session/check', [
            'phone' => self::PHONE,
            'device_id' => 'login-device',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'MSG-USER-005');

        $this->withToken($token)
            ->getJson('/api/customer/profile')
            ->assertUnauthorized();

        $challenge = $this->postJson('/api/auth/otp/request', ['phone' => '+95922345678'])
            ->assertAccepted()
            ->json();
        $this->postJson('/api/auth/otp/verify', [
            'challenge_id' => $challenge['challenge_id'],
            'code' => $challenge['debug_otp'],
            'device_id' => 'login-device',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'MSG-USER-005');
    }

    public function test_admin_cannot_reactivate_a_deleted_customer(): void
    {
        Queue::fake();
        $admin = Admin::factory()->create();
        [$user] = $this->makeCustomerWithSession();
        app(AccountDeletionService::class)->queueDeletion($user);

        $this->actingAs($admin, 'web')
            ->patch('/customers/'.$user->id.'/status', ['status' => 'active'])
            ->assertRedirect();

        $this->assertSame(UserStatus::Deleted, $user->fresh()->status);
        $this->assertNotNull($user->fresh()->deletion_status);
    }

    public function test_completed_deletion_does_not_restore_the_original_account_on_re_registration(): void
    {
        [$user] = $this->makeCustomerWithSession();
        $otp = $this->requestDeleteOtp($user);
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/customer/delete', [
                'password' => '123456',
                'challenge_id' => $otp['challenge_id'],
                'code' => $otp['debug_otp'],
                'confirm' => true,
            ])
            ->assertOk();

        $this->waitForOtpCooldown();
        $challenge = $this->postJson('/api/auth/otp/request', ['phone' => '+95922345678'])
            ->assertAccepted()
            ->json();
        $verify = $this->postJson('/api/auth/otp/verify', [
            'challenge_id' => $challenge['challenge_id'],
            'code' => $challenge['debug_otp'],
            'device_id' => 'login-device',
        ])->assertOk()->json();

        $this->assertSame('register', $verify['next_step']);

        $this->postJson('/api/auth/register', [
            'verification_token' => $verify['verification_token'],
            'name' => 'New Owner',
            'password' => '123456',
            'password_confirmation' => '123456',
            'lang' => 'en',
        ], ['X-Device-Id' => 'login-device'])->assertCreated();

        $this->assertSame(1, User::query()->where('phone', self::PHONE)->count());
        $this->assertNotSame($user->id, User::query()->where('phone', self::PHONE)->value('id'));
        $this->assertTrue(User::withTrashed()->findOrFail($user->id)->trashed());
    }

    public function test_retention_purge_is_a_no_op_until_periods_are_configured(): void
    {
        [$user] = $this->makeCustomerWithSession();
        $wallet = $this->makeWallet($user);
        $transaction = LedgerTransaction::factory()->create([
            'wallet_id' => $wallet->id,
            'status' => LedgerTransactionStatus::Completed,
        ]);
        $payment = BillPayment::query()->create([
            'ledger_transaction_id' => $transaction->id,
            'broadband_account_number' => '12345678',
            'status' => BillPaymentStatus::Completed,
            'snapshot' => ['amount' => 1500],
        ]);

        $otp = $this->requestDeleteOtp($user);
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/customer/delete', [
                'password' => '123456',
                'challenge_id' => $otp['challenge_id'],
                'code' => $otp['debug_otp'],
                'confirm' => true,
            ])
            ->assertOk();

        $this->artisan('account-deletion:purge-expired')->assertSuccessful();
        $this->assertSame(['amount' => 1500], $payment->fresh()->snapshot);
    }

    public function test_configured_retention_expiration_redacts_remaining_financial_identifiers(): void
    {
        config()->set('account_deletion.financial_retention_days', 1);
        [$user] = $this->makeCustomerWithSession();
        $wallet = $this->makeWallet($user);
        $transaction = LedgerTransaction::factory()->create([
            'wallet_id' => $wallet->id,
            'status' => LedgerTransactionStatus::Completed,
            'amount' => 2200,
        ]);
        $payment = BillPayment::query()->create([
            'ledger_transaction_id' => $transaction->id,
            'broadband_account_number' => '12345678',
            'status' => BillPaymentStatus::Completed,
            'snapshot' => ['amount' => 2200],
            'remark' => 'paid by customer',
        ]);

        $otp = $this->requestDeleteOtp($user);
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/customer/delete', [
                'password' => '123456',
                'challenge_id' => $otp['challenge_id'],
                'code' => $otp['debug_otp'],
                'confirm' => true,
            ])
            ->assertOk();

        $this->travel(2)->days();
        $this->artisan('account-deletion:purge-expired')->assertSuccessful();

        $payment->refresh();
        $this->assertNull($payment->broadband_account_number);
        $this->assertNull($payment->snapshot);
        $this->assertNull($payment->remark);
        $this->assertDatabaseHas('ledger_transactions', [
            'id' => $transaction->id,
            'amount' => 2200,
        ]);
    }

    public function test_failed_deletion_can_be_retried_without_restoring_personal_data(): void
    {
        Queue::fake();
        [$user] = $this->makeCustomerWithSession();
        $user->forceFill([
            'status' => UserStatus::Deleted,
            'deletion_status' => AccountDeletionStatus::Processing,
            'deletion_reference' => '11111111-1111-1111-1111-111111111111',
            'deletion_requested_at' => now(),
        ])->save();

        (new ProcessAccountDeletionJob($user->id))->failed(new \RuntimeException('queue failed'));

        $failed = $user->fresh();
        $this->assertSame(AccountDeletionStatus::Failed, $failed->deletion_status);
        $this->assertSame('Aung Test', $failed->name);
        $this->assertSame(self::PHONE, $failed->phone);

        Queue::fake();
        $this->artisan('account-deletion:retry')->assertSuccessful();
        Queue::assertPushed(
            ProcessAccountDeletionJob::class,
            fn (ProcessAccountDeletionJob $job) => $job->userId === $user->id && $job->queue === 'account-deletion',
        );

        app(AccountDeletionService::class)->process($user->id);
        $completed = User::withTrashed()->findOrFail($user->id);
        $this->assertSame(AccountDeletionStatus::Completed, $completed->deletion_status);
        $this->assertSame('Deleted user', $completed->name);
        $this->assertNotSame(self::PHONE, $completed->phone);
    }

    public function test_public_account_deletion_page_is_available_without_login(): void
    {
        $this->get('/account-deletion')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/AccountDeletion')
                ->where('status', null)
                ->has('supportPhones')
                ->where('translations.account_deletion.title', 'Chen Guang account deletion')
                ->where('translations.account_deletion.send_code', 'Send verification code')
                ->where('debugOtp', null));
    }

    public function test_public_account_deletion_page_uses_myanmar_and_chinese_translations(): void
    {
        $this->from('/account-deletion')->post('/locale/my')->assertRedirect('/account-deletion');

        $this->get('/account-deletion')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'my')
                ->where('translations.account_deletion.title', 'Chen Guang အကောင့်ဖျက်ရန်')
                ->where('translations.account_deletion.delete', 'အကောင့်ဖျက်ရန်'));

        $this->from('/account-deletion')->post('/locale/zh')->assertRedirect('/account-deletion');

        $this->get('/account-deletion')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'zh')
                ->where('translations.account_deletion.title', 'Chen Guang 账户删除')
                ->where('translations.account_deletion.delete', '删除账户'));
    }

    public function test_public_account_deletion_errors_follow_the_selected_locale(): void
    {
        $this->from('/account-deletion')->post('/locale/my')->assertRedirect('/account-deletion');

        $this->from('/account-deletion')
            ->post('/account-deletion/otp', ['phone' => ''])
            ->assertRedirect('/account-deletion')
            ->assertSessionHasErrors(['phone' => 'account_deletion.phone_required']);

        [$user] = $this->makeCustomerWithSession();
        $challenge = app(AccountDeletionService::class)->requestWebOtp(self::PHONE, '127.0.0.1');

        $this->from('/account-deletion')
            ->post('/account-deletion', [
                'phone' => '+95922345678',
                'challenge_id' => $challenge['challenge_id'],
                'code' => '000000',
                'confirm' => '1',
            ])
            ->assertRedirect('/account-deletion')
            ->assertSessionHasErrors(['code' => 'account_deletion.otp_invalid']);

        $this->assertSame(UserStatus::Active, $user->fresh()->status);
    }

    public function test_public_deletion_request_does_not_reveal_unknown_phones(): void
    {
        $challenge = app(AccountDeletionService::class)->requestWebOtp(self::PHONE, '127.0.0.1');

        $this->from('/account-deletion')
            ->post('/account-deletion', [
                'phone' => '+95922345678',
                'challenge_id' => $challenge['challenge_id'],
                'code' => $challenge['debug_otp'],
                'confirm' => '1',
            ])
            ->assertRedirect('/account-deletion')
            ->assertSessionHas('deletion_notice', 'generic');

        $this->assertDatabaseMissing('users', ['phone' => self::PHONE]);
    }

    public function test_public_deletion_request_verifies_otp_and_deletes_the_account(): void
    {
        [$user] = $this->makeCustomerWithSession();
        $this->post('/account-deletion/otp', ['phone' => '+95922345678'])
            ->assertRedirect()
            ->assertSessionHas('debug_otp');

        $debugOtp = session('debug_otp');

        $this->get('/account-deletion')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/AccountDeletion')
                ->where('otpSent', true)
                ->where('debugOtp', $debugOtp));

        $this->waitForOtpCooldown();
        $challenge = app(AccountDeletionService::class)->requestWebOtp(self::PHONE, '127.0.0.1');

        $this->from('/account-deletion')
            ->post('/account-deletion', [
                'phone' => '+95922345678',
                'challenge_id' => $challenge['challenge_id'],
                'code' => '000000',
                'confirm' => '1',
            ])
            ->assertRedirect('/account-deletion')
            ->assertSessionHasErrors('code')
            ->assertSessionHas('otp_sent', true)
            ->assertSessionHas('challenge_id');

        $this->get('/account-deletion')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/AccountDeletion')
                ->where('otpSent', true)
                ->has('challengeId'));

        $this->assertSame(UserStatus::Active, $user->fresh()->status);

        $this->waitForOtpCooldown();
        $challenge = app(AccountDeletionService::class)->requestWebOtp(self::PHONE, '127.0.0.1');
        $response = $this->from('/account-deletion')
            ->post('/account-deletion', [
                'phone' => '+95922345678',
                'challenge_id' => $challenge['challenge_id'],
                'code' => $challenge['debug_otp'],
                'confirm' => '1',
            ]);

        $user->refresh();
        $response
            ->assertRedirect(route('account-deletion.status', $user->deletion_reference))
            ->assertSessionHas('deletion_notice', 'submitted');

        $this->get(route('account-deletion.status', $user->deletion_reference))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/AccountDeletion')
                ->where('status.deletion_status', 'completed')
                ->where('status.deletion_reference', $user->deletion_reference)
                ->where('statusMissing', false)
                ->missing('status.phone')
                ->missing('status.name'));

        $this->get('/account-deletion/status/11111111-1111-1111-1111-111111111111')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/AccountDeletion')
                ->where('status', null)
                ->where('statusMissing', true));

        $this->assertTrue(User::withTrashed()->findOrFail($user->id)->trashed());
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function makeCustomerWithSession(): array
    {
        $user = User::factory()->create([
            'phone' => self::PHONE,
            'name' => 'Aung Test',
            'password' => '123456',
            'broadband_account_number' => '12345678',
            'service_type' => 'CG',
        ]);
        $token = $user->createToken('flutter')->plainTextToken;
        $user->deviceTokens()->create(['token' => 'device-token', 'platform' => 'android']);

        return [$user, $token];
    }

    private function makeWallet(User $user): Wallet
    {
        return $user->wallet()->create([
            'balance' => 1500,
            'status' => WalletStatus::Active,
            'version' => 1,
        ]);
    }

    /**
     * @return array{challenge_id: string, debug_otp: string}
     */
    private function requestDeleteOtp(User $user): array
    {
        return $this->actingAs($user, 'sanctum')
            ->postJson('/api/customer/delete/otp')
            ->assertAccepted()
            ->json();
    }

    private function waitForOtpCooldown(): void
    {
        $this->travel(((int) config('otp.resend_cooldown')) + 1)->seconds();
    }
}
