<?php

namespace Tests\Unit;

use App\Services\Auth\Otp\YunpianOtpProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mockery;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Tests\TestCase;

class YunpianOtpProviderTest extends TestCase
{
    private const CACHE_PREFIX = 'otp:yunpian:';

    private const FIXED_REFERENCE = '00000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'test-app-key',
            'otp.cache_store' => 'array',
            'services.yunpian.api_key' => 'test-yunpian-api-key',
            'services.yunpian.template' => '【Test签名】您的验证码是{code}，请勿泄露。',
            'services.yunpian.ttl' => 300,
            'services.yunpian.timeout' => 10,
        ]);
        Cache::store('array')->flush();
    }

    protected function tearDown(): void
    {
        Str::createUuidsNormally();

        parent::tearDown();
    }

    public function test_successful_send_uses_national_number_and_code_can_be_verified_once(): void
    {
        Http::fake([
            'https://sms.yunpian.com/v2/sms/single_send.json' => Http::response([
                'code' => 0,
                'msg' => '发送成功',
            ]),
        ]);

        $challenge = (new YunpianOtpProvider)->send('+8613812345678');

        $this->assertNotNull($challenge->debugCode);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $challenge->debugCode);
        $stored = Cache::store('array')->get(self::CACHE_PREFIX.$challenge->providerReference);
        $this->assertIsArray($stored);
        $this->assertSame('13812345678', $stored['phone']);
        $this->assertSame(0, $stored['attempts']);
        $this->assertNotSame($challenge->debugCode, $stored['code_hash']);

        Http::assertSent(function (Request $request) use ($challenge): bool {
            $contentType = $request->header('Content-Type')[0] ?? '';

            return $request->method() === 'POST'
                && $request->url() === 'https://sms.yunpian.com/v2/sms/single_send.json'
                && $request['apikey'] === 'test-yunpian-api-key'
                && $request['mobile'] === '13812345678'
                && $request['text'] === '【Test签名】您的验证码是'.$challenge->debugCode.'，请勿泄露。'
                && str_starts_with($contentType, 'application/x-www-form-urlencoded');
        });
        Http::assertSentCount(1);

        $this->assertTrue((new YunpianOtpProvider)->verify($challenge->providerReference, $challenge->debugCode));
        $this->assertFalse((new YunpianOtpProvider)->verify($challenge->providerReference, $challenge->debugCode));
        $this->assertNull(Cache::store('array')->get(self::CACHE_PREFIX.$challenge->providerReference));
    }

    public function test_wrong_codes_are_limited_to_five_attempts(): void
    {
        Http::fake([
            'https://sms.yunpian.com/v2/sms/single_send.json' => Http::response(['code' => 0]),
        ]);

        $provider = new YunpianOtpProvider;
        $challenge = $provider->send('13812345678');
        $wrongCode = $challenge->debugCode === '000000' ? '000001' : '000000';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->assertFalse($provider->verify($challenge->providerReference, $wrongCode));
        }

        $this->assertFalse($provider->verify($challenge->providerReference, $challenge->debugCode));
        $this->assertNull(Cache::store('array')->get(self::CACHE_PREFIX.$challenge->providerReference));
    }

    public function test_expired_and_unknown_references_return_false(): void
    {
        Http::fake([
            'https://sms.yunpian.com/v2/sms/single_send.json' => Http::response(['code' => 0]),
        ]);

        $provider = new YunpianOtpProvider;
        $challenge = $provider->send('13812345678');

        $this->travel(301)->seconds();

        $this->assertFalse($provider->verify($challenge->providerReference, '123456'));
        $this->assertFalse($provider->verify('unknown-reference', '123456'));
    }

    public function test_yunpian_error_is_logged_without_secrets_or_plaintext_code_and_clears_cache(): void
    {
        $this->useFixedReference();
        $sentText = '';
        Http::fake(function (Request $request) use (&$sentText) {
            $sentText = (string) $request['text'];
            preg_match('/您的验证码是(\d{6})/', $sentText, $matches);

            return Http::response([
                'code' => 22,
                'msg' => 'rate limit for '.($matches[1] ?? '').' with test-yunpian-api-key',
            ]);
        });
        Log::shouldReceive('warning')
            ->once()
            ->with('Yunpian OTP request was rejected.', Mockery::on(function (array $context) use (&$sentText): bool {
                preg_match('/您的验证码是(\d{6})/', $sentText, $matches);
                $logged = json_encode($context);

                return is_string($logged)
                    && isset($matches[1])
                    && ! str_contains($logged, $matches[1])
                    && ! str_contains($logged, 'test-yunpian-api-key')
                    && str_contains($logged, 'rate limit');
            }));

        try {
            (new YunpianOtpProvider)->send('+8613812345678');
            $this->fail('Expected Yunpian rejection to throw.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Yunpian rejected the OTP request.', $exception->getMessage());
        }

        preg_match('/您的验证码是(\d{6})/', $sentText, $matches);
        $this->assertNotEmpty($matches[1] ?? null);
        $this->assertNull(Cache::store('array')->get(self::CACHE_PREFIX.self::FIXED_REFERENCE));
    }

    public function test_network_failure_clears_cached_challenge(): void
    {
        $this->useFixedReference();
        Http::fake(fn (Request $request) => throw new ConnectionException('Connection failed.'));

        try {
            (new YunpianOtpProvider)->send('13812345678');
            $this->fail('Expected a network failure to throw.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Yunpian OTP provider is unavailable.', $exception->getMessage());
        }

        $this->assertNull(Cache::store('array')->get(self::CACHE_PREFIX.self::FIXED_REFERENCE));
    }

    public function test_invalid_mainland_mobile_number_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('valid mainland China mobile number');

        (new YunpianOtpProvider)->send('+8612312345678');
    }

    private function useFixedReference(): void
    {
        Str::createUuidsUsing(fn () => Uuid::fromString(self::FIXED_REFERENCE));
    }
}
