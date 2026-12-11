<?php

namespace App\Http\Controllers\Api\Geocoding;

use App\Http\Controllers\Controller;
use App\Services\Geocoding\NominatimReverseGeocoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReverseGeocodeController extends Controller
{
    public function __invoke(Request $request, NominatimReverseGeocoder $geocoder): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $locale = $request->getPreferredLanguage(['en', 'my', 'zh']) ?? 'en';

        return response()->json([
            'data' => [
                'address' => $geocoder->reverse(
                    (float) $validated['latitude'],
                    (float) $validated['longitude'],
                    $locale,
                ),
            ],
        ]);
    }
}
