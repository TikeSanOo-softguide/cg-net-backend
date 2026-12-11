<?php

namespace App\Services\Package;

use App\Enums\BrandColor;
use App\Models\CgNetProduct;
use Illuminate\Support\Facades\DB;

class CgNetPackageCatalogSync
{
    public function __construct(private CgNetProductCatalog $providerCatalog) {}

    public function sync(): void
    {
        $catalogs = [
            'CG_NET' => $this->providerCatalog->products(),
            'FTTH' => $this->providerCatalog->productsForServiceType('FTTH'),
            'CG' => $this->providerCatalog->productsForServiceType('CG'),
        ];
        $syncedAt = now();

        DB::transaction(function () use ($catalogs, $syncedAt): void {
            foreach ($catalogs as $type => $products) {
                $productIds = [];

                foreach ($products as $index => $product) {
                    $productId = $product['productID'];
                    $productIds[] = $productId;

                    $record = CgNetProduct::query()->firstOrNew([
                        'type' => $type,
                        'product_id' => $productId,
                    ]);

                    if (!$record->exists) {
                        $record->is_active = true;
                        $record->is_special = false;
                        $record->sort_order = $index;
                    }

                    $record->fill([
                        'product_name' => $product['productName'],
                        'product_name_en' => $record->product_name_en ?? $product['productName'],
                        'product_name_my' => $record->product_name_my ?? $product['productName'],
                        'product_name_zh' => $record->product_name_zh ?? $product['productName'],
                        'product_price' => $product['productPrice'],
                        'month_cycle' => $product['monthCycle'],
                        'month_cycle_unit' => $product['monthCycleUnit'],
                        'product_line' => $product['productLine'],
                        'product_line_en' => $record->product_line_en ?? $product['productLine'],
                        'product_line_my' => $record->product_line_my ?? $product['productLine'],
                        'product_line_zh' => $record->product_line_zh ?? $product['productLine'],
                        'product_speed' => $product['productSpeed'],
                        'total_data' => $product['totalData'],
                        'installation_fee' => $product['installationFee'],
                        'display_color' => $record->display_color ?? BrandColor::Primary->value,
                        'is_available' => true,
                        'last_synced_at' => $syncedAt,
                    ]);
                    $record->save();
                }

                $unavailable = CgNetProduct::query()->where('type', $type);

                if ($productIds !== []) {
                    $unavailable->whereNotIn('product_id', $productIds);
                }

                $unavailable->update(['is_available' => false]);
            }
        });
    }
}
