<?php

namespace App\Services\Package;

use App\Models\CgNetProduct;

class CgNetPackageCatalog
{
    /**
     * @return list<CgNetProduct>
     */
    public function productsForManagement(): array
    {
        return CgNetProduct::query()
            ->orderByRaw("case type when 'FTTH' then 0 when 'CG' then 1 else 2 end")
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * Saved catalog rows for the admin card preview.
     *
     * @return array{cgNet: list<array<string, mixed>>, ftth: list<array<string, mixed>>, cg: list<array<string, mixed>>}
     */
    public function productsForPreview(): array
    {
        $grouped = [
            'cgNet' => [],
            'ftth' => [],
            'cg' => [],
        ];

        $products = CgNetProduct::query()
            ->where('is_active', true)
            ->where('is_available', true)
            ->get()
            ->sort(function (CgNetProduct $left, CgNetProduct $right): int {
                return $left->sort_order <=> $right->sort_order
                    ?: (int) $right->is_special <=> (int) $left->is_special
                    ?: strcasecmp($left->product_name, $right->product_name)
                    ?: strcmp($left->product_id, $right->product_id);
            })
            ->values();

        foreach ($products as $product) {
            $key = match ($product->type) {
                'FTTH' => 'ftth',
                'CG', 'CG Router' => 'cg',
                default => 'cgNet',
            };

            $grouped[$key][] = [
                'productID' => $product->product_id,
                'productName' => $product->product_name,
                'productPrice' => (float) $product->product_price,
                'monthCycle' => (int) $product->month_cycle,
                'monthCycleUnit' => $product->month_cycle_unit,
                'productLine' => $product->product_line,
                'productSpeed' => $product->product_speed,
                'totalData' => $product->total_data,
                'productNameEn' => $product->product_name_en ?: $product->product_name,
                'productNameMy' => $product->product_name_my ?: $product->product_name,
                'productNameZh' => $product->product_name_zh ?: $product->product_name,
                'productLineEn' => $product->product_line_en ?: $product->product_line,
                'productLineMy' => $product->product_line_my ?: $product->product_line,
                'productLineZh' => $product->product_line_zh ?: $product->product_line,
                'displayColor' => $product->display_color,
            ];
        }

        return $grouped;
    }
}
