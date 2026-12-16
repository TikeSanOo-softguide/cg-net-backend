<?php

namespace App\Http\Controllers\Api\Package;

use App\Enums\MessageCode;
use App\Http\Controllers\Controller;
use App\Services\Package\CgNetProductCatalog;
use App\Services\Package\CustomizedCgNetProductList;
use App\Support\ApiMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class CgNetProductController extends Controller
{
    public function __construct(
        private CgNetProductCatalog $catalog,
        private CustomizedCgNetProductList $customizedProducts,
    ) {}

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

        $products = $this->customizedProducts->format($products, 'CG_NET');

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

        $products = $this->customizedProducts->format($products, $type);

        return response()->json([
            'ErrCode' => 0,
            'Message' => 'ok',
            'result' => $products,
        ]);
    }
}
