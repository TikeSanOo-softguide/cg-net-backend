<?php

namespace App\Http\Controllers\Api\Package;

use App\Http\Controllers\Controller;
use App\Http\Resources\Package\NetworkResource;
use App\Models\CgNetProduct;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NetworkController extends Controller
{
    /**
     * GET /networks
     */
    public function index(Request $request): JsonResource
    {
        $networks = CgNetProduct::query()
            ->where('is_active', true)
            ->where('is_available', true)
            ->select('product_line')
            ->selectRaw('COALESCE(MAX(product_line_en), product_line) as name_en')
            ->selectRaw('COALESCE(MAX(product_line_zh), product_line) as name_zh')
            ->selectRaw('COALESCE(MAX(product_line_my), product_line) as name_my')
            ->groupBy('product_line')
            ->orderBy('product_line')
            ->get();

        return NetworkResource::collection($networks);
    }
}
