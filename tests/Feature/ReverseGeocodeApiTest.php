<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReverseGeocodeApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.nominatim.base_url' => 'https://nominatim.test',
            'services.nominatim.user_agent' => 'CG-NET-Test/1.0',
            'services.nominatim.min_interval_ms' => 0,
            'services.overpass.base_url' => 'https://overpass.test/interpreter',
        ]);
    }

    public function test_reverse_geocode_requires_authentication(): void
    {
        $this->getJson('/api/installation-application/reverse-geocode?latitude=16.8&longitude=96.1')
            ->assertUnauthorized();
    }

    public function test_customer_can_reverse_geocode_a_pin(): void
    {
        Http::fake([
            'https://nominatim.test/reverse*' => Http::response([
                'address' => [
                    'road' => 'Pyay Road',
                    'suburb' => 'Kamayut',
                    'city' => 'Yangon',
                ],
                'display_name' => 'Pyay Road, Kamayut, Yangon, Myanmar',
            ], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('reverse-geocode')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/installation-application/reverse-geocode?latitude=16.825&longitude=96.131')
            ->assertOk()
            ->assertJsonPath('data.address', 'Pyay Road, Kamayut, Yangon');

        Http::assertSent(function ($request) {
            return str_starts_with($request->url(), 'https://nominatim.test/reverse')
                && (string) $request['lat'] === '16.825'
                && (string) $request['lon'] === '96.131'
                && $request->hasHeader('User-Agent', 'CG-NET-Test/1.0');
        });
    }

    public function test_cached_coordinates_do_not_call_nominatim_again(): void
    {
        Http::fake([
            'https://nominatim.test/reverse*' => Http::response([
                'address' => [
                    'road' => 'Pyay Road',
                    'city' => 'Yangon',
                ],
            ], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('reverse-geocode')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/installation-application/reverse-geocode?latitude=16.825110&longitude=96.131220')
            ->assertOk();
        $this->withToken($token)
            ->getJson('/api/installation-application/reverse-geocode?latitude=16.825111&longitude=96.131221')
            ->assertOk()
            ->assertJsonPath('data.address', 'Pyay Road, Yangon');

        Http::assertSentCount(1);
        $this->assertTrue(Cache::has('nominatim:reverse:16.82511:96.13122:en'));
    }

    public function test_reverse_geocode_uses_the_street_level_name_when_the_building_has_no_road(): void
    {
        Http::fake([
            'https://nominatim.test/reverse*' => Http::sequence()
                ->push([
                    'address' => [
                        'neighbourhood' => 'Kamayut',
                        'city' => 'Yangon',
                    ],
                ], 200)
                ->push([
                    'address' => [
                        'residential' => 'Small Lane',
                        'suburb' => 'Kamayut',
                        'city' => 'Yangon',
                    ],
                ], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('reverse-geocode')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/installation-application/reverse-geocode?latitude=16.8&longitude=96.1')
            ->assertOk()
            ->assertJsonPath('data.address', 'Small Lane, Kamayut, Yangon');

        Http::assertSentCount(2);
    }

    public function test_reverse_geocode_uses_the_nearest_named_road_when_nominatim_has_none(): void
    {
        Http::fake([
            'https://nominatim.test/reverse*' => Http::response([
                'address' => [
                    'suburb' => 'Kamayut',
                    'city' => 'Yangon',
                ],
            ], 200),
            'https://overpass.test/interpreter' => Http::response([
                'elements' => [
                    [
                        'tags' => ['name' => 'Main Road'],
                        'center' => ['lat' => 16.90, 'lon' => 96.20],
                    ],
                    [
                        'tags' => ['name' => 'Lane 4'],
                        'center' => ['lat' => 16.801, 'lon' => 96.101],
                    ],
                ],
            ], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('reverse-geocode')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/installation-application/reverse-geocode?latitude=16.8&longitude=96.1')
            ->assertOk()
            ->assertJsonPath('data.address', 'Lane 4, Kamayut, Yangon');
    }

    public function test_nominatim_failure_returns_null_address(): void
    {
        Http::fake([
            'https://nominatim.test/reverse*' => Http::response(['error' => 'Unavailable'], 503),
            'https://overpass.test/interpreter' => Http::response(['elements' => []], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('reverse-geocode')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/installation-application/reverse-geocode?latitude=16.8&longitude=96.1')
            ->assertOk()
            ->assertJsonPath('data.address', null);
    }

    public function test_customer_can_forward_geocode_an_address(): void
    {
        Http::fake([
            'https://nominatim.test/search*' => Http::response([
                [
                    'lat' => '16.8250000',
                    'lon' => '96.1310000',
                    'address' => [
                        'road' => 'Pyay Road',
                        'suburb' => 'Kamayut',
                        'city' => 'Yangon',
                    ],
                    'display_name' => 'Pyay Road, Kamayut, Yangon, Myanmar',
                ],
            ], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('forward-geocode')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/installation-application/geocode?q=Pyay%20Road%20Kamayut')
            ->assertOk()
            ->assertJsonPath('data.latitude', 16.825)
            ->assertJsonPath('data.longitude', 96.131)
            ->assertJsonPath('data.address', 'Pyay Road, Kamayut, Yangon');

        Http::assertSent(function ($request) {
            return str_starts_with($request->url(), 'https://nominatim.test/search')
                && (string) $request['q'] === 'Pyay Road Kamayut'
                && (string) $request['countrycodes'] === 'mm';
        });
    }

    public function test_forward_geocode_returns_null_when_nothing_matches(): void
    {
        Http::fake([
            'https://nominatim.test/search*' => Http::response([], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('forward-geocode')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/installation-application/geocode?q=unknown-place')
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_admin_reverse_geocode_uses_the_same_formatter_as_mobile(): void
    {
        Http::fake([
            'https://nominatim.test/reverse*' => Http::response([
                'name' => 'Some POI',
                'address' => [
                    'road' => 'Pyay Road',
                    'suburb' => 'Kamayut',
                    'city' => 'Yangon',
                ],
                'display_name' => 'Some POI, Pyay Road, Kamayut, Yangon, Myanmar',
            ], 200),
        ]);

        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'web')
            ->getJson('/service-requests/installations/reverse-geocode?latitude=16.825&longitude=96.131')
            ->assertOk()
            ->assertJsonPath('data.address', 'Pyay Road, Kamayut, Yangon');
    }
}
