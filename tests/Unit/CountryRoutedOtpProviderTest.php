<?php

namespace Tests\Unit;

use App\Services\Auth\Otp\CountryRoutedOtpProvider;
use App\Services\Auth\Otp\OtpChallenge;
use App\Services\Auth\Otp\OtpProviderInterface;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class CountryRoutedOtpProviderTest extends TestCase
{
    public function test_country_routed_provider_is_bound_by_the_container(): void
    {
        foreach (['smspoh', 'country_routed'] as $providerName) {
            config(['otp.provider' => $providerName]);
            $this->app->forgetInstance(OtpProviderInterface::class);

            $this->assertInstanceOf(CountryRoutedOtpProvider::class, app(OtpProviderInterface::class));
        }
    }

    public function test_myanmar_uses_sms_poh_for_send_and_verify(): void
    {
        $smsPoh = Mockery::mock(OtpProviderInterface::class);
        $yunpian = Mockery::mock(OtpProviderInterface::class);
        $smsPoh->shouldReceive('send')
            ->once()
            ->with('+95922345678')
            ->andReturn(new OtpChallenge('request-123', '123456'));
        $smsPoh->shouldReceive('verify')
            ->once()
            ->with('request-123', '123456')
            ->andReturn(true);
        $yunpian->shouldNotReceive('send');
        $yunpian->shouldNotReceive('verify');

        $provider = new CountryRoutedOtpProvider($smsPoh, $yunpian);
        $challenge = $provider->send('+95922345678');

        $this->assertSame('smspoh:request-123', $challenge->providerReference);
        $this->assertSame('123456', $challenge->debugCode);
        $this->assertTrue($provider->verify($challenge->providerReference, '123456'));
    }

    public function test_china_uses_yunpian_for_send_and_verify(): void
    {
        $smsPoh = Mockery::mock(OtpProviderInterface::class);
        $yunpian = Mockery::mock(OtpProviderInterface::class);
        $smsPoh->shouldNotReceive('send');
        $smsPoh->shouldNotReceive('verify');
        $yunpian->shouldReceive('send')
            ->once()
            ->with('+8613812345678')
            ->andReturn(new OtpChallenge('reference-456'));
        $yunpian->shouldReceive('verify')
            ->once()
            ->with('reference-456', '654321')
            ->andReturn(true);

        $provider = new CountryRoutedOtpProvider($smsPoh, $yunpian);
        $challenge = $provider->send('+8613812345678');

        $this->assertSame('yunpian:reference-456', $challenge->providerReference);
        $this->assertTrue($provider->verify($challenge->providerReference, '654321'));
    }

    public function test_unsupported_countries_and_invalid_china_numbers_are_rejected(): void
    {
        $provider = new CountryRoutedOtpProvider(
            Mockery::mock(OtpProviderInterface::class),
            Mockery::mock(OtpProviderInterface::class),
        );

        foreach (['+66812345678', '+447911123456', '+8612312345678'] as $phone) {
            try {
                $provider->send($phone);
                $this->fail("Expected {$phone} to be rejected.");
            } catch (RuntimeException) {
                $this->assertTrue(true);
            }
        }
    }
}
