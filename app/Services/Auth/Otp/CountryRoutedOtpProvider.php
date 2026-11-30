<?php

namespace App\Services\Auth\Otp;

use RuntimeException;

final class CountryRoutedOtpProvider implements OtpProviderInterface
{
    private const PROVIDER_SMSPOH = 'smspoh';

    private const PROVIDER_YUNPIAN = 'yunpian';

    public function __construct(
        private readonly OtpProviderInterface $smsPoh,
        private readonly OtpProviderInterface $yunpian,
    ) {}

    public function send(string $phone): OtpChallenge
    {
        [$providerName, $provider] = $this->providerForPhone($phone);
        $challenge = $provider->send($phone);

        return new OtpChallenge(
            providerReference: $providerName.':'.$challenge->providerReference,
            debugCode: $challenge->debugCode,
        );
    }

    public function verify(string $providerReference, string $code): bool
    {
        $separator = strpos($providerReference, ':');

        if ($separator === false) {
            return false;
        }

        $providerName = substr($providerReference, 0, $separator);
        $reference = substr($providerReference, $separator + 1);
        $provider = match ($providerName) {
            self::PROVIDER_SMSPOH => $this->smsPoh,
            self::PROVIDER_YUNPIAN => $this->yunpian,
            default => null,
        };

        return $provider?->verify($reference, $code) ?? false;
    }

    /**
     * @return array{string, OtpProviderInterface}
     */
    private function providerForPhone(string $phone): array
    {
        $number = str_starts_with($phone, '+') ? substr($phone, 1) : $phone;

        if (str_starts_with($number, '95')) {
            return [self::PROVIDER_SMSPOH, $this->smsPoh];
        }

        if (
            str_starts_with($number, '86')
            && preg_match('/^1[3-9]\d{9}$/D', substr($number, 2)) === 1
        ) {
            return [self::PROVIDER_YUNPIAN, $this->yunpian];
        }

        throw new RuntimeException('No OTP provider is configured for this country.');
    }
}
