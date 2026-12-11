<?php

namespace App\Http\Controllers\Api\Geocoding;

use App\Http\Controllers\Controller;
use App\Services\Geocoding\NominatimReverseGeocoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ForwardGeocodeController extends Controller
{
    public function __invoke(Request $request, NominatimReverseGeocoder $geocoder): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $locale = $request->getPreferredLanguage(['en', 'my', 'zh']) ?? 'en';

        return response()->json([
            'data' => $geocoder->search($validated['q'], $locale),
        ]);
    }
}
