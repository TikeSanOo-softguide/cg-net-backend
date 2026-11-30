<?php

namespace App\Services\Auth\Otp;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

final class YunpianOtpProvider implements OtpProviderInterface
{
    private const ENDPOINT = 'https://sms.yunpian.com/v2/sms/single_send.json';

    private const MAX_ATTEMPTS = 5;

    public function send(string $phone): OtpChallenge
    {
        $mobile = $this->normalizeMobile($phone);
        [$apiKey, $template] = $this->configuration();
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $reference = (string) Str::uuid();
        $ttl = max(1, (int) config('services.yunpian.ttl', 300));
        $expiresAt = now()->addSeconds($ttl)->timestamp;
        $cache = $this->cache();
        $cacheKey = $this->cacheKey($reference);

        $cache->put($cacheKey, [
            'code_hash' => $this->hashCode($code),
            'phone' => $mobile,
            'attempts' => 0,
            'expires_at' => $expiresAt,
        ], $ttl);

        try {
            $response = Http::asForm()
                ->timeout(max(1, (int) config('services.yunpian.timeout', 10)))
                ->post(self::ENDPOINT, [
                    'apikey' => $apiKey,
                    'mobile' => $mobile,
                    'text' => str_replace('{code}', $code, $template),
                ]);
        } catch (ConnectionException $exception) {
            $cache->forget($cacheKey);
            Log::warning('Yunpian OTP request failed due to a network error.');

            throw new RuntimeException('Yunpian OTP provider is unavailable.', 0, $exception);
        }

        if (! $response->successful() || $response->json('code') !== 0) {
            $cache->forget($cacheKey);
            $this->logRejection($response, $apiKey, $code);

            throw new RuntimeException('Yunpian rejected the OTP request.');
        }

        $debugCode = app()->environment(['local', 'testing']) ? $code : null;

        return new OtpChallenge(providerReference: $reference, debugCode: $debugCode);
    }

    public function verify(string $providerReference, string $code): bool
    {
        $cache = $this->cache();
        $cacheKey = $this->cacheKey($providerReference);
        $state = $cache->get($cacheKey);

        if (! is_array($state) || ! is_string($state['code_hash'] ?? null)) {
            return false;
        }

        $attempts = (int) ($state['attempts'] ?? 0);
        if ($attempts >= self::MAX_ATTEMPTS) {
            $cache->forget($cacheKey);

            return false;
        }

        if (hash_equals($state['code_hash'], $this->hashCode($code))) {
            $cache->forget($cacheKey);

            return true;
        }

        $attempts++;
        if ($attempts >= self::MAX_ATTEMPTS) {
            $cache->forget($cacheKey);

            return false;
        }

        $state['attempts'] = $attempts;
        $remainingTtl = (int) ($state['expires_at'] ?? 0) - now()->timestamp;
        if ($remainingTtl <= 0) {
            $cache->forget($cacheKey);

            return false;
        }

        $cache->put($cacheKey, $state, $remainingTtl);

        return false;
    }

    private function normalizeMobile(string $phone): string
    {
        $mobile = str_starts_with($phone, '+86')
            ? substr($phone, 3)
            : (str_starts_with($phone, '86') ? substr($phone, 2) : $phone);

        if (preg_match('/^1[3-9]\d{9}$/D', $mobile) !== 1) {
            throw new RuntimeException('Yunpian requires a valid mainland China mobile number.');
        }

        return $mobile;
    }

    /** @return array{string, string} */
    private function configuration(): array
    {
        $apiKey = (string) config('services.yunpian.api_key');
        $template = (string) config('services.yunpian.template');

        if ($apiKey === '' || trim($template) === '') {
            throw new RuntimeException('Yunpian API key and approved OTP template must be configured.');
        }

        if (
            ! str_contains($template, '{code}')
            || preg_match('/^【[^】]+】/u', $template) !== 1
        ) {
            throw new RuntimeException(
                'Yunpian OTP template must start with its approved full-width signature and contain {code}.',
            );
        }

        return [$apiKey, $template];
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function cache(): Repository
    {
        return Cache::store(config('otp.cache_store', 'redis'));
    }

    private function cacheKey(string $reference): string
    {
        return 'otp:yunpian:'.$reference;
    }

    private function logRejection(Response $response, string $apiKey, string $otp): void
    {
        $message = $response->json('msg');
        $message = is_string($message) && $message !== '' ? $message : 'No provider message.';

        foreach ([$apiKey, $otp] as $secret) {
            if ($secret !== '') {
                $message = str_replace($secret, '[redacted]', $message);
            }
        }

        Log::warning('Yunpian OTP request was rejected.', [
            'http_status' => $response->status(),
            'code' => $response->json('code'),
            'msg' => $message,
        ]);
    }
}
