<?php

namespace App\Http\Resources\Customer;

use App\Models\CustomerPackage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{package: CustomerPackage, customizedNames: array<string, mixed>|null} $resource
 */
class CustomerPackageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $customerPackage = $this->resource['package'];
        $customizedNames = $this->resource['customizedNames'] ?? null;
        $package = $customerPackage->package;
        $snapshot = $customerPackage->packageOrder?->snapshot ?? [];

        return [
            'id' => $customerPackage->id,
            'package_id' => $customerPackage->package_id,
            'details' => [
                'price' => $package?->price ?? $snapshot['product_price'] ?? null,
                'network_name' => $customizedNames['network_name'] ?? [
                    'en' => $package?->network?->name_en ?? $snapshot['product_line'] ?? null,
                    'zh' => $package?->network?->name_zh,
                    'my' => $package?->network?->name_my,
                ],
                ...($customizedNames !== null ? ['package_name' => $customizedNames['package_name']] : []),
                'speed' => [
                    'mbps' => $package?->speed?->mbps ?? $snapshot['product_speed'] ?? null,
                ],
                'term' => [
                    'months' => $package?->term?->months ?? $snapshot['term_months'] ?? null,
                    'cycle' => $snapshot['term_cycle'] ?? $snapshot['term_months'] ?? null,
                    'cycle_unit' => $snapshot['term_cycle_unit'] ?? $snapshot['month_cycle_unit'] ?? '月',
                ],
            ],
            'starts_at' => $customerPackage->starts_at,
            'expires_at' => $customerPackage->expires_at,
            'status' => $customerPackage->status->value,
            'created_at' => $customerPackage->created_at,
            'updated_at' => $customerPackage->updated_at,
        ];
    }
}
