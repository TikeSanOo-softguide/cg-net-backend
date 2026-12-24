<?php

namespace App\Http\Controllers\Api\Package;

use App\Http\Controllers\Controller;
use App\Http\Resources\Package\CgNetProductResource;
use App\Models\CgNetProduct;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PackageController extends Controller
{
    /**
     * GET /packages
     */
    public function index(Request $request): JsonResource
    {
        $products = CgNetProduct::query()
            ->where('is_active', true)
            ->where('is_available', true)
            ->orderBy('sort_order')
            ->get();

        return CgNetProductResource::collection($products);
    }

    /**
     * GET /packages/recommended
     */
    public function recommended(Request $request): JsonResource
    {
        $products = CgNetProduct::query()
            ->where('is_active', true)
            ->where('is_available', true)
            ->where('is_special', true)
            ->orderBy('sort_order')
            ->get();

        return CgNetProductResource::collection($products);
    }

    /**
     * GET /packages/{id}
     */
    public function show(int $id): JsonResource
    {
        $product = CgNetProduct::query()
            ->where('is_active', true)
            ->where('is_available', true)
            ->findOrFail($id);

        return CgNetProductResource::make($product);
    }
}
