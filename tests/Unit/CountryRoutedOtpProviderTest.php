<?php

namespace Tests\Unit;

use App\Services\Auth\Otp\CountryRoutedOtpProvider;
use App\Services\Auth\Otp\D7NetworksOtpProvider;
use App\Services\Auth\Otp\OtpProviderInterface;
use App\Services\Auth\Otp\SmsPohOtpProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CountryRoutedOtpProviderTest extends TestCase
{
    public function test_country_routed_configuration_binds_country_routing_provider(): void
    {
        config(['otp.provider' => 'country_routed']);
        $this->app->forgetInstance(OtpProviderInterface::class);

        $this->assertInstanceOf(CountryRoutedOtpProvider::class, $this->app->make(OtpProviderInterface::class));
    }

    public function test_chinese_numbers_use_d7_for_sending_and_verification(): void
    {
        config([
            'otp.d7.base_url' => 'https://d7.test',
            'otp.d7.api_token' => 'd7-api-token',
            'otp.d7.flow_id' => 'china-login',
        ]);
        Http::fake([
            'd7.test/verify/v2/otp/send-otp' => Http::response([
                'request_id' => 'd7-otp-id',
                'status' => 'accepted',
            ]),
            'd7.test/verify/v2/otp/verify-otp' => Http::sequence()
                ->push(['status' => 'APPROVED'])
                ->push(['status' => 'FAILED']),
        ]);
        $provider = new CountryRoutedOtpProvider(new D7NetworksOtpProvider(), new SmsPohOtpProvider());

        $challenge = $provider->send('8613812345678');

        $this->assertSame('d7:d7-otp-id', $challenge->providerReference);
        $this->assertTrue($provider->verify($challenge->providerReference, '123456'));
        $this->assertFalse($provider->verify($challenge->providerReference, '654321'));

        Http::assertSent(fn(Request $request): bool => str_ends_with(
            $request->url(),
            '/verify/v2/otp/send-otp',
        ) &&
            $request->hasHeader('Authorization', 'Bearer d7-api-token') &&
            $request['recipient'] === '+8613812345678' &&
            $request['flow_id'] === 'china-login');
        Http::assertSent(fn(Request $request): bool => str_ends_with(
            $request->url(),
            '/verify/v2/otp/verify-otp',
        ) &&
            $request['otp_id'] === 'd7-otp-id' &&
            in_array($request['otp_code'], ['123456', '654321'], true));
        Http::assertSentCount(3);
    }

    public function test_myanmar_numbers_use_smspoh_for_sending_and_verification(): void
    {
        config([
            'otp.smspoh.base_url' => 'https://smspoh.test/api/otp',
            'otp.smspoh.api_key' => 'sms-key',
            'otp.smspoh.api_secret' => 'sms-secret',
            'otp.smspoh.sender_id' => 'CGNET',
            'otp.smspoh.brand' => 'CGNET',
        ]);
        Http::fake([
            'smspoh.test/api/otp/request*' => Http::response(['requestId' => 'smspoh-otp-id']),
            'smspoh.test/api/otp/verify*' => Http::response(['verified' => true]),
        ]);
        $provider = new CountryRoutedOtpProvider(new D7NetworksOtpProvider(), new SmsPohOtpProvider());

        $challenge = $provider->send('95922345678');

        $this->assertSame('smspoh:smspoh-otp-id', $challenge->providerReference);
        $this->assertTrue($provider->verify($challenge->providerReference, '123456'));

        Http::assertSent(fn(Request $request): bool => str_contains($request->url(), '/api/otp/request') &&
            str_contains($request->url(), 'to=95922345678'));
        Http::assertSent(fn(Request $request): bool => str_contains($request->url(), '/api/otp/verify') &&
            str_contains($request->url(), 'requestId=smspoh-otp-id') &&
            str_contains($request->url(), 'code=123456'));
        Http::assertSentCount(2);
    }
}
