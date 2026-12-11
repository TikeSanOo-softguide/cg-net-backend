<?php

namespace App\Services\Auth\Otp;

final class CountryRoutedOtpProvider implements OtpProviderInterface
{
    private const D7_REFERENCE_PREFIX = 'd7:';

    private const SMSPOH_REFERENCE_PREFIX = 'smspoh:';

    public function __construct(
        private readonly D7NetworksOtpProvider $d7,
        private readonly SmsPohOtpProvider $smsPoh,
    ) {}

    public function send(string $phone): OtpChallenge
    {
        if (str_starts_with($phone, '+86') || str_starts_with($phone, '86')) {
            $challenge = $this->d7->send($phone);

            return new OtpChallenge(self::D7_REFERENCE_PREFIX . $challenge->providerReference);
        }

        $challenge = $this->smsPoh->send($phone);

        return new OtpChallenge(self::SMSPOH_REFERENCE_PREFIX . $challenge->providerReference);
    }

    public function verify(string $providerReference, string $code): bool
    {
        if (str_starts_with($providerReference, self::D7_REFERENCE_PREFIX)) {
            return $this->d7->verify(substr($providerReference, strlen(self::D7_REFERENCE_PREFIX)), $code);
        }

        if (str_starts_with($providerReference, self::SMSPOH_REFERENCE_PREFIX)) {
            return $this->smsPoh->verify(substr($providerReference, strlen(self::SMSPOH_REFERENCE_PREFIX)), $code);
        }

        return false;
    }
}
