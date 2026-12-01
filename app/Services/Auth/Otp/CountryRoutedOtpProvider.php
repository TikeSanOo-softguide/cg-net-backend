<?php

namespace App\Services\Auth\Otp;

use RuntimeException;

final class CountryRoutedOtpProvider implements OtpProviderInterface
{
    private const SMSPOH_PREFIX = 'smspoh:';

    private const INFOBIP_PREFIX = 'infobip:';

    public function send(string $phone): OtpChallenge
    {
        $normalized = ltrim($phone, '+');

        if (str_starts_with($normalized, '95')) {
            $challenge = (new SmsPohOtpProvider())->send($phone);

            return new OtpChallenge(self::SMSPOH_PREFIX . $challenge->providerReference);
        }

        if (str_starts_with($normalized, '86')) {
            $challenge = $this->infobipProvider()->send($phone);

            return new OtpChallenge(self::INFOBIP_PREFIX . $challenge->providerReference);
        }

        throw new RuntimeException('OTP destination country is not supported.');
    }

    public function verify(string $providerReference, string $code): bool
    {
        if (str_starts_with($providerReference, self::SMSPOH_PREFIX)) {
            $reference = substr($providerReference, strlen(self::SMSPOH_PREFIX));

            return (new SmsPohOtpProvider())->verify($reference, $code);
        }

        if (str_starts_with($providerReference, self::INFOBIP_PREFIX)) {
            $reference = substr($providerReference, strlen(self::INFOBIP_PREFIX));

            return $this->infobipProvider()->verify($reference, $code);
        }

        throw new RuntimeException('OTP provider reference is invalid.');
    }

    private function infobipProvider(): InfobipOtpProvider
    {
        $applicationId = (string) config('otp.infobip.application_id');
        $messageId = (string) config('otp.infobip.message_id');

        return new InfobipOtpProvider(
            $applicationId !== '' ? $applicationId : null,
            $messageId !== '' ? $messageId : null,
        );
    }
}
