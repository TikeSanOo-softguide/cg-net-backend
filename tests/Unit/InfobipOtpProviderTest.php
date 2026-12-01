<?php

namespace Tests\Unit;

use App\Services\Auth\Otp\CountryRoutedOtpProvider;
use App\Services\Auth\Otp\InfobipOtpProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InfobipOtpProviderTest extends TestCase
{
    public function test_send_routes_myanmar_number_through_smspoh(): void
    {
        config()->set('otp.smspoh.base_url', 'https://sms.test/api/otp');
        config()->set('otp.smspoh.api_key', 'test-key');
        config()->set('otp.smspoh.api_secret', 'test-secret');
        config()->set('otp.smspoh.sender_id', 'sender');
        config()->set('otp.smspoh.brand', 'CG');

        Http::fake([
            'https://sms.test/api/otp/request*' => Http::response(['requestId' => 'sms-request-123'], 200),
        ]);

        $challenge = (new CountryRoutedOtpProvider())->send('95922345678');

        $this->assertSame('smspoh:sms-request-123', $challenge->providerReference);
        Http::assertSent(
            fn(Request $request): bool => str_starts_with($request->url(), 'https://sms.test/api/otp/request') &&
                str_contains($request->url(), 'to=95922345678'),
        );
    }

    public function test_send_routes_china_number_through_infobip(): void
    {
        config()->set('otp.infobip.base_url', 'https://example.api.infobip.com');
        config()->set('otp.infobip.api_key', 'test-key');
        config()->set('otp.infobip.application_id', 'default-app');
        config()->set('otp.infobip.message_id', 'default-message');

        Http::fake([
            'https://example.api.infobip.com/2fa/2/pin' => Http::response(['pinId' => 'pin-456'], 200),
        ]);

        $challenge = (new CountryRoutedOtpProvider())->send('8613812345678');

        $this->assertSame('infobip:pin-456', $challenge->providerReference);
        Http::assertSent(
            fn(Request $request): bool => $request['applicationId'] === 'default-app' &&
                $request['messageId'] === 'default-message' &&
                $request['to'] === '+8613812345678',
        );
    }

    public function test_verify_uses_infobip_pin_endpoint(): void
    {
        config()->set('otp.infobip.base_url', 'https://example.api.infobip.com');
        config()->set('otp.infobip.api_key', 'test-key');
        config()->set('otp.infobip.application_id', 'default-app');
        config()->set('otp.infobip.message_id', 'default-message');

        Http::fake([
            'https://example.api.infobip.com/2fa/2/pin/pin-123/verify' => Http::response(['verified' => true], 200),
        ]);

        $this->assertTrue((new InfobipOtpProvider())->verify('pin-123', '123456'));
        Http::assertSent(
            fn(Request $request): bool => $request->url() ===
                'https://example.api.infobip.com/2fa/2/pin/pin-123/verify' && $request['pin'] === '123456',
        );
    }

    public function test_country_router_verifies_infobip_reference_with_infobip(): void
    {
        config()->set('otp.infobip.base_url', 'https://example.api.infobip.com');
        config()->set('otp.infobip.api_key', 'test-key');
        config()->set('otp.infobip.application_id', 'default-app');
        config()->set('otp.infobip.message_id', 'default-message');

        Http::fake([
            'https://example.api.infobip.com/2fa/2/pin/pin-456/verify' => Http::response(['verified' => true], 200),
        ]);

        $this->assertTrue((new CountryRoutedOtpProvider())->verify('infobip:pin-456', '654321'));
    }
}
