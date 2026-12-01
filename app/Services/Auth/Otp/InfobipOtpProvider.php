<?php

namespace App\Services\Auth\Otp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class InfobipOtpProvider implements OtpProviderInterface
{
    public function __construct(
        private readonly ?string $applicationId = null,
        private readonly ?string $messageId = null,
    ) {}

    public function send(string $phone): OtpChallenge
    {
        $phone = str_starts_with($phone, '+') ? $phone : '+' . $phone;
        $this->assertConfigured();

        try {
            $response = Http::acceptJson()
                ->withHeaders(['Authorization' => 'App ' . (string) config('otp.infobip.api_key')])
                ->timeout((int) config('otp.infobip.timeout', 10))
                ->post($this->url('/2fa/2/pin'), [
                    'applicationId' => $this->applicationId ?? (string) config('otp.infobip.application_id'),
                    'messageId' => $this->messageId ?? (string) config('otp.infobip.message_id'),
                    'to' => $phone,
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('OTP provider is unavailable.', 0, $exception);
        }

        $pinId = $response->successful() ? $response->json('pinId') ?? $response->json('messages.0.pinId') : null;
        if (!is_string($pinId) || $pinId === '') {
            throw new RuntimeException(
                sprintf(
                    'OTP provider rejected the request (HTTP %d): %s',
                    $response->status(),
                    (string) ($response->json('requestError.serviceException.text') ??
                        ($response->json('text') ?? 'no message')),
                ),
            );
        }

        return new OtpChallenge($pinId);
    }

    public function verify(string $providerReference, string $code): bool
    {
        $this->assertConfigured();

        try {
            $response = Http::acceptJson()
                ->withHeaders(['Authorization' => 'App ' . (string) config('otp.infobip.api_key')])
                ->timeout((int) config('otp.infobip.timeout', 10))
                ->post($this->url('/2fa/2/pin/' . rawurlencode($providerReference) . '/verify'), [
                    'pin' => $code,
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('OTP provider is unavailable.', 0, $exception);
        }

        if (!$response->successful()) {
            return false;
        }

        return (bool) ($response->json('verified') ??
            ($response->json('pinValid') ?? ($response->json('pinVerified') ?? false)));
    }

    private function assertConfigured(): void
    {
        $baseUrl = rtrim((string) config('otp.infobip.base_url'), '/');
        $apiKey = (string) config('otp.infobip.api_key');
        $applicationId = $this->applicationId ?? (string) config('otp.infobip.application_id');
        $messageId = $this->messageId ?? (string) config('otp.infobip.message_id');

        if ($baseUrl === '' || $apiKey === '' || $applicationId === '' || $messageId === '') {
            throw new RuntimeException('Infobip OTP credentials are not configured.');
        }
    }

    private function url(string $path): string
    {
        $baseUrl = rtrim((string) config('otp.infobip.base_url'), '/');
        if ($baseUrl !== '' && !str_starts_with($baseUrl, 'http://') && !str_starts_with($baseUrl, 'https://')) {
            $baseUrl = 'https://' . $baseUrl;
        }

        return $baseUrl . $path;
    }
}
