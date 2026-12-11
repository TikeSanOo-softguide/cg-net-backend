<?php

namespace App\Http\Controllers\Api\Package;

use App\Enums\MessageCode;
use App\Http\Controllers\Controller;
use App\Models\CgNetProduct;
use App\Services\Package\CgNetProductCatalog;
use App\Support\ApiMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class CgNetProductController extends Controller
{
    public function __construct(private CgNetProductCatalog $catalog) {}

    /**
     * GET /web-app/cg-net-products
     *
     * Same WalletApp call as the installation catalog: CGNETProductInfoListAPI.
     */
    public function index(): JsonResponse
    {
        try {
            $products = $this->catalog->products();
        } catch (RuntimeException $exception) {
            Log::warning('Chen Guang product catalog unavailable.', [
                'error' => $exception->getMessage(),
            ]);

            return response()->json(ApiMessage::attach(MessageCode::PkgCatalogUnavailable), 503);
        }

        return response()->json([
            'ErrCode' => 0,
            'Message' => 'ok',
            'result' => $products,
        ]);
    }

    public function ftth(): JsonResponse
    {
        return $this->productsForType('FTTH');
    }

    public function cg(): JsonResponse
    {
        return $this->productsForType('CG');
    }

    public function cgNet(): JsonResponse
    {
        return $this->productsForType('CG_NET');
    }

    private function productsForType(string $type): JsonResponse
    {
        try {
            $products = $type === 'CG_NET' ? $this->catalog->products() : $this->catalog->productsForServiceType($type);
        } catch (RuntimeException $exception) {
            Log::warning('Chen Guang product catalog unavailable.', [
                'type' => $type,
                'error' => $exception->getMessage(),
            ]);

            return response()->json(ApiMessage::attach(MessageCode::PkgCatalogUnavailable), 503);
        }

        $customizationTypes = $type === 'CG' ? ['CG', 'CG Router'] : [$type];
        $customizations = CgNetProduct::query()
            ->whereIn('type', $customizationTypes)
            ->whereIn('product_id', array_column($products, 'productID'))
            ->get()
            ->keyBy('product_id');

        $products = collect($products)
            ->values()
            ->map(function (array $product, int $index) use ($customizations): ?array {
                $customization = $customizations->get($product['productID']);

                if ($customization !== null && !$customization->is_active) {
                    return null;
                }

                return [
                    ...$product,
                    'productNameEn' => $customization?->product_name_en ?? $product['productName'],
                    'productNameMy' => $customization?->product_name_my ?? $product['productName'],
                    'productNameZh' => $customization?->product_name_zh ?? $product['productName'],
                    'productLineEn' => $customization?->product_line_en ?? $product['productLine'],
                    'productLineMy' => $customization?->product_line_my ?? $product['productLine'],
                    'productLineZh' => $customization?->product_line_zh ?? $product['productLine'],
                    'displayColor' => $customization?->display_color,
                    'isSpecial' => $customization?->is_special ?? false,
                    'sortOrder' => $customization?->sort_order ?? $index,
                ];
            })
            ->filter()
            ->sort(function (array $left, array $right): int {
                return $left['sortOrder'] <=> $right['sortOrder'] ?:
                    (int) $right['isSpecial'] <=> (int) $left['isSpecial'] ?:
                    strcasecmp($left['productName'], $right['productName']) ?:
                    strcmp($left['productID'], $right['productID']);
            })
            ->values()
            ->all();

        return response()->json([
            'ErrCode' => 0,
            'Message' => 'ok',
            'result' => $products,
        ]);
    }
}
