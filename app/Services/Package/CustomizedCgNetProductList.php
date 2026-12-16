<?php

namespace App\Services\Package;

use App\Models\CgNetProduct;

class CustomizedCgNetProductList
{
    /**
     * @param  list<array<string, mixed>>  $products
     * @return list<array<string, mixed>>
     */
    public function format(
        array $products,
        string $type,
        bool $hideInactive = true,
        bool $camelCase = true,
        bool $includeDisplayMetadata = true,
    ): array
    {
        $customizationTypes = in_array($type, ['CG', 'CG Router'], true) ? ['CG', 'CG Router'] : [$type];
        $productNameEnKey = $camelCase ? 'productNameEn' : 'product_name_en';
        $productNameMyKey = $camelCase ? 'productNameMy' : 'product_name_my';
        $productNameZhKey = $camelCase ? 'productNameZh' : 'product_name_zh';
        $productLineEnKey = $camelCase ? 'productLineEn' : 'product_line_en';
        $productLineMyKey = $camelCase ? 'productLineMy' : 'product_line_my';
        $productLineZhKey = $camelCase ? 'productLineZh' : 'product_line_zh';
        $displayColorKey = $camelCase ? 'displayColor' : 'display_color';
        $isSpecialKey = $camelCase ? 'isSpecial' : 'is_special';
        $sortOrderKey = $camelCase ? 'sortOrder' : 'sort_order';
        $productIds = array_values(array_filter(array_map(
            static fn (array $product): mixed => $product['productID'] ?? $product['product_id'] ?? null,
            $products,
        ), static fn (mixed $productId): bool => is_string($productId) && $productId !== ''));

        $customizations = CgNetProduct::query()
            ->whereIn('type', $customizationTypes)
            ->whereIn('product_id', $productIds)
            ->get()
            ->keyBy('product_id');

        return collect($products)
            ->values()
            ->map(function (array $product, int $index) use (
                $customizations,
                $hideInactive,
                $productNameEnKey,
                $productNameMyKey,
                $productNameZhKey,
                $productLineEnKey,
                $productLineMyKey,
                $productLineZhKey,
                $displayColorKey,
                $isSpecialKey,
                $sortOrderKey,
            ): ?array {
                $productId = $product['productID'] ?? $product['product_id'] ?? '';
                $customization = $customizations->get($productId);

                if ($hideInactive && $customization !== null && !$customization->is_active) {
                    return null;
                }

                $productName = $product['productName'] ?? $product['product_name'] ?? '';
                $productLine = $product['productLine'] ?? $product['product_line'] ?? '';

                return [
                    ...$product,
                    $productNameEnKey => $customization?->product_name_en ?? $productName,
                    $productNameMyKey => $customization?->product_name_my ?? $productName,
                    $productNameZhKey => $customization?->product_name_zh ?? $productName,
                    $productLineEnKey => $customization?->product_line_en ?? $productLine,
                    $productLineMyKey => $customization?->product_line_my ?? $productLine,
                    $productLineZhKey => $customization?->product_line_zh ?? $productLine,
                    $displayColorKey => $customization?->display_color,
                    $isSpecialKey => $customization?->is_special ?? false,
                    $sortOrderKey => $customization?->sort_order ?? $index,
                ];
            })
            ->filter()
            ->sort(function (array $left, array $right) use ($sortOrderKey, $isSpecialKey): int {
                return $left[$sortOrderKey] <=> $right[$sortOrderKey] ?:
                    (int) $right[$isSpecialKey] <=> (int) $left[$isSpecialKey] ?:
                    strcasecmp(
                        $left['productName'] ?? $left['product_name'] ?? '',
                        $right['productName'] ?? $right['product_name'] ?? '',
                    ) ?:
                    strcmp(
                        (string) ($left['productID'] ?? $left['product_id'] ?? ''),
                        (string) ($right['productID'] ?? $right['product_id'] ?? ''),
                    );
            })
            ->values()
            ->map(function (array $product) use (
                $includeDisplayMetadata,
                $displayColorKey,
                $isSpecialKey,
                $sortOrderKey,
            ): array {
                if (!$includeDisplayMetadata) {
                    unset($product[$displayColorKey], $product[$isSpecialKey], $product[$sortOrderKey]);
                }

                return $product;
            })
            ->all();
    }
}
