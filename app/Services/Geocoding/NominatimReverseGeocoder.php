<?php

namespace App\Services\Geocoding;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class NominatimReverseGeocoder
{
    public function reverse(float $latitude, float $longitude, string $locale = 'en'): ?string
    {
        $locale = $this->normalizedLocale($locale);
        $cacheKey = sprintf(
            'nominatim:reverse:%s:%s:%s',
            number_format($latitude, 5, '.', ''),
            number_format($longitude, 5, '.', ''),
            $locale,
        );

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $result = $this->jsonGet('reverse', [
            'format' => 'jsonv2',
            'lat' => $latitude,
            'lon' => $longitude,
            'zoom' => 18,
            'addressdetails' => 1,
        ], $locale, 'Nominatim reverse geocode');

        if (!is_array($result) || $this->streetName($result) === null) {
            $streetLevel = $this->jsonGet('reverse', [
                'format' => 'jsonv2',
                'lat' => $latitude,
                'lon' => $longitude,
                'zoom' => 17,
                'addressdetails' => 1,
            ], $locale, 'Nominatim reverse geocode');
            if (is_array($streetLevel) && $this->streetName($streetLevel) !== null) {
                $result = $streetLevel;
            }
        }

        $address = $this->format(is_array($result) ? $result : null);
        if (!is_array($result) || $this->streetName($result) === null) {
            $road = $this->nearestRoadName($latitude, $longitude);
            if ($road !== null) {
                $address = $address === null ? $road : $road . ', ' . $address;
            }
        }

        if ($address === null) {
            return null;
        }

        Cache::put(
            $cacheKey,
            $address,
            now()->addSeconds(max(60, (int) config('services.nominatim.cache_ttl', 2592000))),
        );

        return $address;
    }

    private function nearestRoadName(float $latitude, float $longitude): ?string
    {
        $query = sprintf(
            '[out:json][timeout:8];way(around:150,%.7F,%.7F)["highway"]["name"];out center 15;',
            $latitude,
            $longitude,
        );

        try {
            $response = Http::acceptJson()
                ->asForm()
                ->connectTimeout(3)
                ->timeout(8)
                ->post(rtrim((string) config('services.overpass.base_url'), '/'), [
                    'data' => $query,
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('Nearest road lookup connection failed.', [
                'error' => $exception->getMessage(),
            ]);

            return null;
        } catch (Throwable $exception) {
            Log::warning('Nearest road lookup failed.', [
                'error' => $exception->getMessage(),
            ]);

            return null;
        }

        if (!$response->successful()) {
            return null;
        }

        $elements = $response->json('elements');
        if (!is_array($elements)) {
            return null;
        }

        $bestName = null;
        $bestDistance = null;
        foreach ($elements as $element) {
            if (!is_array($element)) {
                continue;
            }
            $tags = $element['tags'] ?? null;
            $center = $element['center'] ?? null;
            $name = is_array($tags) ? ($tags['name'] ?? null) : null;
            if (!is_string($name) || trim($name) === '' || !is_array($center)) {
                continue;
            }
            $lat = isset($center['lat']) ? (float) $center['lat'] : null;
            $lon = isset($center['lon']) ? (float) $center['lon'] : null;
            if ($lat === null || $lon === null) {
                continue;
            }
            $distance = (($lat - $latitude) ** 2) + (($lon - $longitude) ** 2);
            if ($bestDistance === null || $distance < $bestDistance) {
                $bestDistance = $distance;
                $bestName = trim($name);
            }
        }

        return $bestName;
    }

    /**
     * @return array{latitude: float, longitude: float, address: string}|null
     */
    public function search(string $query, string $locale = 'en'): ?array
    {
        $query = trim($query);
        if ($query === '') {
            return null;
        }

        $locale = $this->normalizedLocale($locale);
        $cacheKey = sprintf('nominatim:search:%s:%s', md5(mb_strtolower($query)), $locale);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['latitude'], $cached['longitude'], $cached['address'])) {
            return $cached;
        }

        $results = $this->jsonGet('search', [
            'format' => 'jsonv2',
            'q' => $query,
            'limit' => 1,
            'addressdetails' => 1,
            'countrycodes' => 'mm',
        ], $locale, 'Nominatim forward geocode');

        $first = is_array($results) ? ($results[0] ?? null) : null;
        if (!is_array($first)) {
            return null;
        }

        $latitude = isset($first['lat']) ? (float) $first['lat'] : null;
        $longitude = isset($first['lon']) ? (float) $first['lon'] : null;
        $address = $this->format($first);
        if (
            $latitude === null
            || $longitude === null
            || !is_finite($latitude)
            || !is_finite($longitude)
            || $address === null
        ) {
            return null;
        }

        $hit = [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'address' => $address,
        ];
        Cache::put(
            $cacheKey,
            $hit,
            now()->addSeconds(max(60, (int) config('services.nominatim.cache_ttl', 2592000))),
        );

        return $hit;
    }

    /**
     * @param  array<string, mixed>|null  $result
     */
    public function format(?array $result): ?string
    {
        if ($result === null) {
            return null;
        }

        $rawAddress = $result['address'] ?? null;
        if (is_array($rawAddress)) {
            $first = function (array $keys) use ($rawAddress): ?string {
                foreach ($keys as $key) {
                    $value = $rawAddress[$key] ?? null;
                    if (is_string($value) && trim($value) !== '') {
                        return trim($value);
                    }
                }

                return null;
            };

            $street = trim(implode(' ', array_filter([
                $first(['house_number']),
                $first(self::streetKeys()),
            ])));
            $area = $first(['neighbourhood', 'suburb', 'quarter', 'city_district']);
            $city = $first(['city', 'town', 'village', 'municipality', 'hamlet']);
            $parts = array_values(array_filter([
                $street !== '' ? $street : null,
                $area,
                $city,
                $city === null ? $first(['state']) : null,
            ]));

            if ($parts !== []) {
                return implode(', ', $parts);
            }
        }

        $displayName = $result['display_name'] ?? null;

        return is_string($displayName) && trim($displayName) !== ''
            ? trim($displayName)
            : null;
    }

    /**
     * @param  array<string, mixed>|null  $result
     */
    private function streetName(?array $result): ?string
    {
        $address = $result['address'] ?? null;
        if (!is_array($address)) {
            return null;
        }

        foreach (self::streetKeys() as $key) {
            $value = $address[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function streetKeys(): array
    {
        return [
            'road',
            'residential',
            'living_street',
            'pedestrian',
            'footway',
            'path',
            'cycleway',
            'service',
            'track',
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int|string, mixed>|null
     */
    private function jsonGet(string $path, array $query, string $locale, string $logLabel): mixed
    {
        $this->throttle();

        try {
            $response = Http::acceptJson()
                ->withHeaders([
                    'User-Agent' => (string) config('services.nominatim.user_agent'),
                    'Accept-Language' => $locale,
                ])
                ->connectTimeout(max(1, (int) config('services.nominatim.connect_timeout', 5)))
                ->timeout(max(1, (int) config('services.nominatim.timeout', 8)))
                ->get(rtrim((string) config('services.nominatim.base_url'), '/') . '/' . $path, $query);
        } catch (ConnectionException $exception) {
            Log::warning($logLabel . ' connection failed.', [
                'error' => $exception->getMessage(),
            ]);

            return null;
        } catch (Throwable $exception) {
            Log::warning($logLabel . ' failed.', [
                'error' => $exception->getMessage(),
            ]);

            return null;
        }

        if (!$response->successful()) {
            Log::warning($logLabel . ' returned an error.', [
                'status' => $response->status(),
            ]);

            return null;
        }

        $json = $response->json();

        return is_array($json) ? $json : null;
    }

    private function throttle(): void
    {
        $intervalMs = max(0, (int) config('services.nominatim.min_interval_ms', 1000));
        if ($intervalMs === 0) {
            return;
        }

        $lock = Cache::lock('nominatim:request', 5);
        $lock->block(5);

        try {
            $lastAt = Cache::get('nominatim:last_at');
            if (is_numeric($lastAt)) {
                $elapsedMs = (int) round((microtime(true) - (float) $lastAt) * 1000);
                if ($elapsedMs < $intervalMs) {
                    usleep(($intervalMs - $elapsedMs) * 1000);
                }
            }

            Cache::put('nominatim:last_at', microtime(true), 60);
        } finally {
            $lock->release();
        }
    }

    private function normalizedLocale(string $locale): string
    {
        $locale = strtolower(trim($locale));
        if (str_starts_with($locale, 'zh')) {
            return 'zh';
        }
        if (str_starts_with($locale, 'my')) {
            return 'my';
        }

        return 'en';
    }
}
