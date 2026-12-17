<?php

namespace App\Http\Resources\BroadbandAccount;

use App\Services\Package\CustomizedCgNetProductList;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BroadbandAccountResource extends JsonResource
{
    public function __construct(mixed $resource, private string $serviceType)
    {
        parent::__construct($resource);
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $customizedAccount = app(CustomizedCgNetProductList::class)->format(
            [$this->resource],
            $this->serviceType,
            hideInactive: false,
            camelCase: true,
            includeDisplayMetadata: false,
        )[0] ?? $this->resource;

        return [
            'id' => data_get($customizedAccount, 'id'),
            'account' => data_get($customizedAccount, 'account'),
            'name' => data_get($customizedAccount, 'name'),
            'mobile' => data_get($customizedAccount, 'mobile'),
            'address' => data_get($customizedAccount, 'address'),
            'area' => data_get($customizedAccount, 'area'),
            'productID' => data_get($customizedAccount, 'productID'),
            'productName' => data_get($customizedAccount, 'productName'),
            'productLine' => data_get($customizedAccount, 'productLine'),
            'productNameEn' => data_get($customizedAccount, 'productNameEn'),
            'productNameMy' => data_get($customizedAccount, 'productNameMy'),
            'productNameZh' => data_get($customizedAccount, 'productNameZh'),
            'productLineEn' => data_get($customizedAccount, 'productLineEn'),
            'productLineMy' => data_get($customizedAccount, 'productLineMy'),
            'productLineZh' => data_get($customizedAccount, 'productLineZh'),
            'productSpeed' => data_get($customizedAccount, 'productSpeed'),
            'productPrice' => data_get($customizedAccount, 'productPrice'),
            'starttime' => data_get($customizedAccount, 'starttime'),
            'endtime' => data_get($customizedAccount, 'endtime'),
            'status' => data_get($customizedAccount, 'status'),
            'onlineStatus' => data_get($customizedAccount, 'onlineStatus'),
        ];
    }
}
