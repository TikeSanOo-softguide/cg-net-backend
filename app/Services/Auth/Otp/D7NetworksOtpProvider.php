<?php

namespace App\Services\Auth\Otp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class D7NetworksOtpProvider implements OtpProviderInterface
{
    public function send(string $phone): OtpChallenge
    {
        $apiToken = (string) config('otp.d7.api_token');
        $flowId = (string) config('otp.d7.flow_id');

        if ($apiToken === '' || $flowId === '') {
            throw new RuntimeException('D7 Networks OTP credentials are not configured.');
        }

        try {
            $response = Http::acceptJson()
                ->withToken($apiToken)
                ->timeout(10)
                ->post(rtrim((string) config('otp.d7.base_url'), '/') . '/verify/v2/otp/send-otp', [
                    'recipient' => '+' . ltrim($phone, '+'),
                    'flow_id' => $flowId,
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('OTP provider is unavailable.', 0, $exception);
        }

        // D7's send response example uses request_id; its parameter table uses otp_id.
        $otpId = $response->json('otp_id') ?: $response->json('request_id');

        if ($response->failed() || !is_string($otpId) || $otpId === '') {
            throw new RuntimeException(sprintf(
                'D7 Networks rejected the OTP request (HTTP %d).',
                $response->status(),
            ));
        }

        return new OtpChallenge($otpId);
    }

    public function verify(string $providerReference, string $code): bool
    {
        $apiToken = (string) config('otp.d7.api_token');

        if ($apiToken === '') {
            throw new RuntimeException('D7 Networks API token is not configured.');
        }

        try {
            $response = Http::acceptJson()
                ->withToken($apiToken)
                ->timeout(10)
                ->post(rtrim((string) config('otp.d7.base_url'), '/') . '/verify/v2/otp/verify-otp', [
                    'otp_id' => $providerReference,
                    'otp_code' => $code,
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('OTP provider is unavailable.', 0, $exception);
        }

        return $response->successful() && $response->json('status') === 'APPROVED';
    }
}
