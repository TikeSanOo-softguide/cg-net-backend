<?php

namespace Tests\Unit;

use App\Services\Geocoding\NominatimReverseGeocoder;
use Tests\TestCase;

class NominatimReverseGeocoderTest extends TestCase
{
    public function test_formats_street_area_and_city(): void
    {
        $address = app(NominatimReverseGeocoder::class)->format([
            'address' => [
                'house_number' => '12',
                'road' => 'Pyay Road',
                'suburb' => 'Kamayut',
                'city' => 'Yangon',
            ],
            'display_name' => '12, Pyay Road, Kamayut, Yangon, Myanmar',
        ]);

        $this->assertSame('12 Pyay Road, Kamayut, Yangon', $address);
    }

    public function test_formats_a_small_lane(): void
    {
        $address = app(NominatimReverseGeocoder::class)->format([
            'address' => [
                'footway' => 'Lane 4',
                'suburb' => 'Kamayut',
                'city' => 'Yangon',
            ],
        ]);

        $this->assertSame('Lane 4, Kamayut, Yangon', $address);
    }

    public function test_falls_back_to_display_name(): void
    {
        $address = app(NominatimReverseGeocoder::class)->format([
            'display_name' => '  Somewhere, Myanmar  ',
        ]);

        $this->assertSame('Somewhere, Myanmar', $address);
    }

    public function test_returns_null_when_empty(): void
    {
        $this->assertNull(app(NominatimReverseGeocoder::class)->format([]));
        $this->assertNull(app(NominatimReverseGeocoder::class)->format(null));
    }
}
