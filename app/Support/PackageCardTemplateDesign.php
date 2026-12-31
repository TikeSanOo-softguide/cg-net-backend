<?php

namespace App\Support;

use Illuminate\Validation\Rule;

class PackageCardTemplateDesign
{
    public const VARIANTS = ['classic', 'highlight'];

    public const PROMO_POSITIONS = ['top', 'left-corner'];

    public const BORDER_STYLES = ['solid', 'dashed', 'dotted'];

    public const BUY_NOW_STYLES = ['text', 'button'];

    public const BUY_BUTTON_SIZES = ['sm', 'md', 'lg'];

    public const MAX_FEATURES = 6;

    public const MAX_TABS = 6;

    public const TAB_KEYS = ['cgNet', 'ftth', 'cg'];

    private const IMAGE_LAYOUT_KEYS = [
        'variant', 'radius', 'columns', 'cardWidth', 'cardHeight', 'showPageBackground', 'pageBackgroundUrl',
    ];

    /**
     * @return array<string, array{min: int, max: int}>
     */
    public static function fontLimits(): array
    {
        return [
            'title' => ['min' => 10, 'max' => 18],
            'price' => ['min' => 24, 'max' => 52],
            'period' => ['min' => 10, 'max' => 20],
            'badgeValue' => ['min' => 16, 'max' => 32],
            'badgeUnit' => ['min' => 10, 'max' => 16],
            'feature' => ['min' => 10, 'max' => 16],
            'buy' => ['min' => 8, 'max' => 14],
            'promo' => ['min' => 9, 'max' => 16],
        ];
    }

    /**
     * @return array<string, array{min: int, max: int}>
     */
    public static function layoutLimits(): array
    {
        return [
            'cardWidth' => ['min' => 150, 'max' => 370],
            'cardHeight' => ['min' => 200, 'max' => 360],
            'oneColumnCardHeight' => ['min' => 140, 'max' => 360],
        ];
    }

    /**
     * @return array<string, int>
     */
    public static function layoutSizeDefaults(int $columns = 2): array
    {
        return $columns === 1
            ? ['cardWidth' => 370, 'cardHeight' => 152]
            : ['cardWidth' => 179, 'cardHeight' => 232];
    }

    /**
     * @return array<string, int>
     */
    public static function fontDefaultsForColumns(int $columns = 2): array
    {
        return $columns === 1
            ? [
                'title' => 12,
                'price' => 24,
                'period' => 12,
                'badgeValue' => 28,
                'badgeUnit' => 14,
                'feature' => 14,
                'buy' => 10,
                'promo' => 11,
            ]
            : self::defaults()['fonts'];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(string $variant = 'classic'): array
    {
        $variant = in_array($variant, self::VARIANTS, true) ? $variant : 'classic';
        $accent = '#0100CA';
        $highlight = $variant === 'highlight';

        $design = [
            'layout' => [
                'variant' => $variant,
                'radius' => 8,
                'showBorder' => false,
                'borderStyle' => 'solid',
                'borderWidth' => 1,
                'buyNowStyle' => 'text',
                'buyButtonSize' => 'md',
                'buyButtonRadius' => 30,
                'showShadow' => false,
                'shadowX' => 0,
                'shadowY' => 6,
                'shadowBlur' => 16,
                'shadowSpread' => 0,
                'shadowOpacity' => 20,
                'columns' => 2,
                'cardWidth' => 179,
                'cardHeight' => 232,
                'showWave' => true,
                'showBuyNow' => true,
                'showFeatures' => true,
                'showPromo' => false,
                'promoPosition' => 'top',
                'showPageBackground' => false,
                'pageBackgroundUrl' => '',
            ],
            'colors' => [
                'background' => '#FFFFFF',
                'accent' => $accent,
                'title' => $accent,
                'price' => $accent,
                'period' => $accent,
                'badge' => $accent,
                'feature' => '#6B7280',
                'buy' => '#FFFFFF',
                'promoBg' => '#FFEE13',
                'promoText' => '#173236',
                'border' => '#E5E7EB',
                'shadow' => '#0F172A',
            ],
            'fonts' => [
                'title' => 12,
                'price' => 36,
                'period' => 13,
                'badgeValue' => 22,
                'badgeUnit' => 12,
                'feature' => 12,
                'buy' => 10,
                'promo' => 11,
            ],
            'preview' => [
                'name' => 'Fiber Home',
                'price' => '25000',
                'period' => '/Month',
                'allowance' => '50 Mbps',
                'promo' => [
                    'en' => 'Hot deal',
                    'my' => 'အထူးဈေး',
                    'zh' => '优惠',
                ],
            ],
            'features' => self::defaultFeatures(),
            'tabs' => self::defaultTabs(),
            'promoProducts' => [],
            'cardImages' => [],
        ];

        return $highlight ? self::imageDesign($design) : $design;
    }

    /**
     * @return array<string, mixed>
     */
    private static function imageDesign(array $design): array
    {
        return [
            'layout' => array_intersect_key($design['layout'], array_flip(self::IMAGE_LAYOUT_KEYS)),
            'tabs' => $design['tabs'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultTabs(): array
    {
        return [
            'show' => true,
            'showBorder' => true,
            'borderWidth' => 1,
            'height' => 50,
            'radius' => 8,
            'fontSize' => 15,
            'background' => '#FFFFFF',
            'border' => '#E8EEF5',
            'text' => '#616A78',
            'activeBackground' => '#EBEBFB',
            'activeText' => '#0100CA',
            'items' => array_map(
                fn (string $catalog): array => [
                    'catalog' => $catalog,
                    'show' => true,
                    'label' => self::defaultTabLabels($catalog),
                ],
                self::TAB_KEYS,
            ),
        ];
    }

    /**
     * @return array{en: string, my: string, zh: string}
     */
    public static function defaultTabLabels(string $catalog): array
    {
        $label = match ($catalog) {
            'ftth' => 'FTTH',
            'cg' => 'CG Router',
            default => 'CG-NET',
        };

        return ['en' => $label, 'my' => $label, 'zh' => $label];
    }

    /**
     * @return list<array{en: string, my: string, zh: string}>
     */
    public static function defaultFeatures(): array
    {
        return [
            [
                'en' => 'Unlimited Data',
                'my' => 'အကန့်အသတ်မဲ့ ဒေတာ',
                'zh' => '无限流量',
            ],
            [
                'en' => 'High Speed',
                'my' => 'မြန်နှုန်းမြင့်',
                'zh' => '高速',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $design
     * @return array<string, mixed>
     */
    public static function normalize(array $design): array
    {
        $variant = is_string($design['layout']['variant'] ?? null)
            ? $design['layout']['variant']
            : 'classic';
        $highlight = $variant === 'highlight';
        $defaults = self::defaults();
        $columns = self::intValue($design['layout']['columns'] ?? null, $defaults['layout']['columns'], 1, 2);
        $sizeDefaults = self::layoutSizeDefaults($columns);
        $widthLimit = self::layoutLimits()['cardWidth'];
        $heightLimit = self::layoutLimits()['cardHeight'];
        $maxWidth = $columns === 2 ? 179 : $widthLimit['max'];
        $cardWidth = self::intValue(
            $design['layout']['cardWidth'] ?? null,
            $sizeDefaults['cardWidth'],
            $widthLimit['min'],
            $maxWidth,
        );
        $oneColumnHeight = self::layoutLimits()['oneColumnCardHeight'];
        $minHeight = $columns === 1 ? $oneColumnHeight['min'] : $heightLimit['min'];
        $maxHeight = $columns === 1
            ? min($oneColumnHeight['max'], max($minHeight, $cardWidth - 1))
            : $heightLimit['max'];

        $layout = [
            'variant' => $highlight ? 'highlight' : 'classic',
            'radius' => self::intValue($design['layout']['radius'] ?? null, $defaults['layout']['radius'], 4, 20),
            'columns' => $columns,
            'cardWidth' => $cardWidth,
            'cardHeight' => self::intValue(
                $design['layout']['cardHeight'] ?? null,
                $sizeDefaults['cardHeight'],
                $minHeight,
                $maxHeight,
            ),
            'showPageBackground' => self::boolValue(
                $design['layout']['showPageBackground'] ?? null,
                $defaults['layout']['showPageBackground'],
            ),
            'pageBackgroundUrl' => self::storagePathFromPublicValue($design['layout']['pageBackgroundUrl'] ?? null),
        ];
        $tabs = self::normalizeTabs($design['tabs'] ?? [], $defaults['tabs']);

        if ($highlight) {
            return [
                'layout' => $layout,
                'tabs' => $tabs,
                'cardImages' => self::normalizeCardImages($design['cardImages'] ?? null),
            ];
        }

        return [
            'layout' => [
                ...$layout,
                'showBorder' => self::boolValue(
                    $design['layout']['showBorder'] ?? null,
                    $defaults['layout']['showBorder'],
                ),
                'borderStyle' => in_array($design['layout']['borderStyle'] ?? null, self::BORDER_STYLES, true)
                    ? $design['layout']['borderStyle']
                    : $defaults['layout']['borderStyle'],
                'borderWidth' => self::intValue(
                    $design['layout']['borderWidth'] ?? null,
                    $defaults['layout']['borderWidth'],
                    1,
                    8,
                ),
                'buyNowStyle' => in_array($design['layout']['buyNowStyle'] ?? null, self::BUY_NOW_STYLES, true)
                    ? $design['layout']['buyNowStyle']
                    : $defaults['layout']['buyNowStyle'],
                'buyButtonSize' => in_array($design['layout']['buyButtonSize'] ?? null, self::BUY_BUTTON_SIZES, true)
                    ? $design['layout']['buyButtonSize']
                    : $defaults['layout']['buyButtonSize'],
                'buyButtonRadius' => self::intValue(
                    $design['layout']['buyButtonRadius'] ?? null,
                    $defaults['layout']['buyButtonRadius'],
                    0,
                    30,
                ),
                'showShadow' => self::boolValue(
                    $design['layout']['showShadow'] ?? null,
                    $defaults['layout']['showShadow'],
                ),
                'shadowX' => self::intValue(
                    $design['layout']['shadowX'] ?? null,
                    $defaults['layout']['shadowX'],
                    -20,
                    20,
                ),
                'shadowY' => self::intValue(
                    $design['layout']['shadowY'] ?? null,
                    $defaults['layout']['shadowY'],
                    -20,
                    20,
                ),
                'shadowBlur' => self::intValue(
                    $design['layout']['shadowBlur'] ?? null,
                    $defaults['layout']['shadowBlur'],
                    0,
                    40,
                ),
                'shadowSpread' => self::intValue(
                    $design['layout']['shadowSpread'] ?? null,
                    $defaults['layout']['shadowSpread'],
                    -10,
                    20,
                ),
                'shadowOpacity' => self::intValue(
                    $design['layout']['shadowOpacity'] ?? null,
                    $defaults['layout']['shadowOpacity'],
                    0,
                    100,
                ),
                'showWave' => self::boolValue($design['layout']['showWave'] ?? null, $defaults['layout']['showWave']),
                'showBuyNow' => self::boolValue($design['layout']['showBuyNow'] ?? null, $defaults['layout']['showBuyNow']),
                'showFeatures' => self::boolValue(
                    $design['layout']['showFeatures'] ?? null,
                    $defaults['layout']['showFeatures'],
                ),
                'showPromo' => self::boolValue($design['layout']['showPromo'] ?? null, $defaults['layout']['showPromo']),
                'promoPosition' => in_array($design['layout']['promoPosition'] ?? null, self::PROMO_POSITIONS, true)
                    ? $design['layout']['promoPosition']
                    : $defaults['layout']['promoPosition'],
            ],
            'colors' => self::normalizeColors($design['colors'] ?? [], $defaults['colors']),
            'fonts' => self::normalizeFonts($design['fonts'] ?? [], $defaults['fonts']),
            'preview' => self::normalizePreview($design['preview'] ?? [], $defaults['preview']),
            'features' => self::normalizeFeatures($design['features'] ?? null),
            'tabs' => $tabs,
            'promoProducts' => self::normalizePromoProducts($design['promoProducts'] ?? null),
            'cardImages' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function fillMultipartLists(array $design): array
    {
        // Browsers omit empty arrays and objects when building FormData.
        $design += ['features' => [], 'promoProducts' => [], 'cardImages' => []];

        foreach (['features', 'promoProducts', 'cardImages'] as $key) {
            if (! is_array($design[$key] ?? null)) {
                $design[$key] = [];
            }
        }

        if (is_array($design['tabs'] ?? null)) {
            if (! is_array($design['tabs']['items'] ?? null)) {
                $design['tabs']['items'] = [];
            }
        }

        return $design;
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(bool $imageDesign = false, string $prefix = 'design'): array
    {
        $hex = ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        $rules = [
            $prefix => ['required', 'array'],
            "{$prefix}.layout" => ['required', 'array'],
            "{$prefix}.layout.variant" => ['required', 'string', Rule::in(self::VARIANTS)],
            "{$prefix}.layout.radius" => ['required', 'integer', 'min:4', 'max:20'],
            "{$prefix}.layout.showBorder" => ['required', 'boolean'],
            "{$prefix}.layout.borderStyle" => ['required', 'string', Rule::in(self::BORDER_STYLES)],
            "{$prefix}.layout.borderWidth" => ['required', 'integer', 'min:1', 'max:8'],
            "{$prefix}.layout.buyNowStyle" => ['required', 'string', Rule::in(self::BUY_NOW_STYLES)],
            "{$prefix}.layout.buyButtonSize" => ['required', 'string', Rule::in(self::BUY_BUTTON_SIZES)],
            "{$prefix}.layout.buyButtonRadius" => ['required', 'integer', 'min:0', 'max:30'],
            "{$prefix}.layout.showShadow" => ['required', 'boolean'],
            "{$prefix}.layout.shadowX" => ['required', 'integer', 'min:-20', 'max:20'],
            "{$prefix}.layout.shadowY" => ['required', 'integer', 'min:-20', 'max:20'],
            "{$prefix}.layout.shadowBlur" => ['required', 'integer', 'min:0', 'max:40'],
            "{$prefix}.layout.shadowSpread" => ['required', 'integer', 'min:-10', 'max:20'],
            "{$prefix}.layout.shadowOpacity" => ['required', 'integer', 'min:0', 'max:100'],
            "{$prefix}.layout.columns" => ['required', 'integer', Rule::in([1, 2])],
            "{$prefix}.layout.cardWidth" => [
                'required',
                'integer',
                'min:150',
                'max:370',
                function (string $attribute, mixed $value, \Closure $fail) use ($prefix): void {
                    $columns = (int) request()->input("{$prefix}.layout.columns");
                    if ($columns === 2 && (int) $value > 179) {
                        $fail(__('validation.max.numeric', [
                            'attribute' => $attribute,
                            'max' => 179,
                        ]));
                    }
                },
            ],
            "{$prefix}.layout.cardHeight" => [
                'required',
                'integer',
                'min:140',
                'max:360',
                function (string $attribute, mixed $value, \Closure $fail) use ($prefix): void {
                    $columns = (int) request()->input("{$prefix}.layout.columns");
                    $width = (int) request()->input("{$prefix}.layout.cardWidth");
                    $height = (int) $value;
                    if ($columns !== 1 && $height < 200) {
                        $fail(__('validation.min.numeric', [
                            'attribute' => $attribute,
                            'min' => 200,
                        ]));
                    }
                    if ($columns === 1 && $width > 0 && $height >= $width) {
                        $fail(__('validation.lt.numeric', [
                            'attribute' => $attribute,
                            'value' => $width,
                        ]));
                    }
                },
            ],
            "{$prefix}.layout.showWave" => ['required', 'boolean'],
            "{$prefix}.layout.showBuyNow" => ['required', 'boolean'],
            "{$prefix}.layout.showFeatures" => ['required', 'boolean'],
            "{$prefix}.layout.showPromo" => ['required', 'boolean'],
            "{$prefix}.layout.promoPosition" => ['required', 'string', Rule::in(self::PROMO_POSITIONS)],
            "{$prefix}.layout.showPageBackground" => ['required', 'boolean'],
            "{$prefix}.layout.pageBackgroundUrl" => ['nullable', 'string', 'max:2048'],
            "{$prefix}.colors" => ['required', 'array'],
            "{$prefix}.fonts" => ['required', 'array'],
            "{$prefix}.preview" => ['required', 'array'],
            "{$prefix}.preview.name" => ['required', 'string', 'max:80'],
            "{$prefix}.preview.price" => ['required', 'string', 'max:20'],
            "{$prefix}.preview.period" => ['required', 'string', 'max:20'],
            "{$prefix}.preview.allowance" => ['required', 'string', 'max:40'],
            "{$prefix}.preview.promo" => ['required', 'array'],
            "{$prefix}.preview.promo.en" => ['nullable', 'string', 'max:40'],
            "{$prefix}.preview.promo.my" => ['nullable', 'string', 'max:40'],
            "{$prefix}.preview.promo.zh" => ['nullable', 'string', 'max:40'],
            "{$prefix}.features" => ['present', 'array', 'max:'.self::MAX_FEATURES],
            "{$prefix}.features.*.en" => ['nullable', 'string', 'max:40'],
            "{$prefix}.features.*.my" => ['nullable', 'string', 'max:40'],
            "{$prefix}.features.*.zh" => ['nullable', 'string', 'max:40'],
            "{$prefix}.tabs" => ['required', 'array'],
            "{$prefix}.tabs.show" => ['required', 'boolean'],
            "{$prefix}.tabs.showBorder" => ['required', 'boolean'],
            "{$prefix}.tabs.borderWidth" => ['required', 'integer', 'min:1', 'max:4'],
            "{$prefix}.tabs.height" => ['required', 'integer', 'min:36', 'max:72'],
            "{$prefix}.tabs.radius" => ['required', 'integer', 'min:0', 'max:24'],
            "{$prefix}.tabs.fontSize" => ['required', 'integer', 'min:10', 'max:20'],
            "{$prefix}.tabs.items" => ['present', 'array', 'max:'.self::MAX_TABS],
            "{$prefix}.tabs.items.*.catalog" => ['required', 'string', Rule::in(self::TAB_KEYS)],
            "{$prefix}.tabs.items.*.show" => ['required', 'boolean'],
            "{$prefix}.tabs.items.*.label" => ['required', 'array'],
            "{$prefix}.tabs.items.*.label.en" => ['nullable', 'string', 'max:20'],
            "{$prefix}.tabs.items.*.label.my" => ['nullable', 'string', 'max:20'],
            "{$prefix}.tabs.items.*.label.zh" => ['nullable', 'string', 'max:20'],
            "{$prefix}.promoProducts" => ['present', 'array', 'max:200'],
            "{$prefix}.promoProducts.*" => ['string', 'max:120', 'regex:/^(cgNet|ftth|cg):.+$/'],
            "{$prefix}.cardImages" => [
                'present',
                'array',
                'max:200',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_array($value)) {
                        return;
                    }

                    foreach (array_keys($value) as $key) {
                        if (! is_string($key) || preg_match('/^(cgNet|ftth|cg):.+$/', $key) !== 1 || mb_strlen($key) > 120) {
                            $fail(__('validation.in', ['attribute' => $attribute]));

                            return;
                        }
                    }
                },
            ],
            "{$prefix}.cardImages.*" => ['nullable', 'string', 'max:2048'],
        ];

        foreach (array_keys(self::defaults()['colors']) as $colorKey) {
            $rules["{$prefix}.colors.{$colorKey}"] = $hex;
        }

        foreach (self::fontLimits() as $fontKey => $limit) {
            $rules["{$prefix}.fonts.{$fontKey}"] = [
                'required',
                'integer',
                'min:'.$limit['min'],
                'max:'.$limit['max'],
            ];
        }

        foreach (['background', 'border', 'text', 'activeBackground', 'activeText'] as $tabColorKey) {
            $rules["{$prefix}.tabs.{$tabColorKey}"] = $hex;
        }

        if ($imageDesign) {
            $layoutRules = array_map(fn (string $key): string => "{$prefix}.layout.{$key}", self::IMAGE_LAYOUT_KEYS);
            $rules["{$prefix}.cardImages"][0] = 'sometimes';

            return array_filter($rules, fn (string $key): bool => in_array($key, [$prefix, "{$prefix}.layout", "{$prefix}.tabs", "{$prefix}.cardImages", ...$layoutRules], true)
                || str_starts_with($key, "{$prefix}.tabs.")
                || str_starts_with($key, "{$prefix}.cardImages."), ARRAY_FILTER_USE_KEY);
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $colors
     * @param  array<string, string>  $defaults
     * @return array<string, string>
     */
    private static function normalizeColors(array $colors, array $defaults): array
    {
        $normalized = [];

        foreach ($defaults as $key => $fallback) {
            $value = is_string($colors[$key] ?? null) ? strtoupper($colors[$key]) : $fallback;
            $normalized[$key] = preg_match('/^#[0-9A-F]{6}$/', $value) === 1 ? $value : strtoupper($fallback);
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $fonts
     * @param  array<string, int>  $defaults
     * @return array<string, int>
     */
    private static function normalizeFonts(array $fonts, array $defaults): array
    {
        $normalized = [];

        foreach (self::fontLimits() as $key => $limit) {
            $normalized[$key] = self::intValue($fonts[$key] ?? null, $defaults[$key], $limit['min'], $limit['max']);
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $preview
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private static function normalizePreview(array $preview, array $defaults): array
    {
        $promo = is_array($preview['promo'] ?? null) ? $preview['promo'] : [];

        return [
            'name' => self::textValue($preview['name'] ?? null, $defaults['name'], 80),
            'price' => self::textValue($preview['price'] ?? null, $defaults['price'], 20),
            'period' => self::textValue($preview['period'] ?? null, $defaults['period'], 20),
            'allowance' => self::textValue($preview['allowance'] ?? null, $defaults['allowance'], 40),
            'promo' => [
                'en' => self::textValue($promo['en'] ?? null, $defaults['promo']['en'], 40),
                'my' => self::textValue($promo['my'] ?? null, $defaults['promo']['my'], 40),
                'zh' => self::textValue($promo['zh'] ?? null, $defaults['promo']['zh'], 40),
            ],
        ];
    }

    /**
     * @return list<array{en: string, my: string, zh: string}>
     */
    private static function normalizeFeatures(mixed $features): array
    {
        if (! is_array($features)) {
            return self::defaultFeatures();
        }

        $normalized = [];

        foreach (array_slice($features, 0, self::MAX_FEATURES) as $feature) {
            if (! is_array($feature)) {
                continue;
            }

            $normalized[] = [
                'en' => self::optionalText($feature['en'] ?? null, 40),
                'my' => self::optionalText($feature['my'] ?? null, 40),
                'zh' => self::optionalText($feature['zh'] ?? null, 40),
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private static function normalizeTabs(mixed $tabs, array $defaults): array
    {
        $tabs = is_array($tabs) ? $tabs : [];
        $hasItemsKey = array_key_exists('items', $tabs);
        $rawItems = $hasItemsKey && is_array($tabs['items']) ? $tabs['items'] : ($hasItemsKey ? [] : $defaults['items']);

        if (! array_is_list($rawItems)) {
            $legacyItems = [];

            foreach (self::TAB_KEYS as $key) {
                if (isset($rawItems[$key]) && is_array($rawItems[$key])) {
                    $legacyItems[] = ['catalog' => $key] + $rawItems[$key];
                }
            }

            $rawItems = $legacyItems;
        }

        $normalizedItems = [];

        foreach (array_slice(array_values($rawItems), 0, self::MAX_TABS) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $catalog = is_string($item['catalog'] ?? null) && in_array($item['catalog'], self::TAB_KEYS, true)
                ? $item['catalog']
                : null;

            if ($catalog === null) {
                continue;
            }

            $label = is_array($item['label'] ?? null) ? $item['label'] : [];
            $defaultLabel = self::defaultTabLabels($catalog);

            $normalizedItems[] = [
                'catalog' => $catalog,
                'show' => self::boolValue($item['show'] ?? null, true),
                'label' => [
                    'en' => self::textValue($label['en'] ?? null, $defaultLabel['en'], 20),
                    'my' => self::textValue($label['my'] ?? null, $defaultLabel['my'], 20),
                    'zh' => self::textValue($label['zh'] ?? null, $defaultLabel['zh'], 20),
                ],
            ];
        }

        $colors = self::normalizeColors($tabs, [
            'background' => $defaults['background'],
            'border' => $defaults['border'],
            'text' => $defaults['text'],
            'activeBackground' => $defaults['activeBackground'],
            'activeText' => $defaults['activeText'],
        ]);

        return [
            'show' => self::boolValue($tabs['show'] ?? null, $defaults['show']),
            'showBorder' => self::boolValue($tabs['showBorder'] ?? null, $defaults['showBorder']),
            'borderWidth' => self::intValue($tabs['borderWidth'] ?? null, $defaults['borderWidth'], 1, 4),
            'height' => self::intValue($tabs['height'] ?? null, $defaults['height'], 36, 72),
            'radius' => self::intValue($tabs['radius'] ?? null, $defaults['radius'], 0, 24),
            'fontSize' => self::intValue($tabs['fontSize'] ?? null, $defaults['fontSize'], 10, 20),
            'background' => $colors['background'],
            'border' => $colors['border'],
            'text' => $colors['text'],
            'activeBackground' => $colors['activeBackground'],
            'activeText' => $colors['activeText'],
            'items' => $normalizedItems,
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function normalizeCardImages(mixed $images): array
    {
        if (! is_array($images)) {
            return [];
        }

        $normalized = [];

        foreach ($images as $key => $value) {
            if (! is_string($key) || mb_strlen($key) > 120 || preg_match('/^(cgNet|ftth|cg):.+$/', $key) !== 1) {
                continue;
            }

            $path = self::storagePathFromPublicValue($value);

            if ($path === '') {
                continue;
            }

            $normalized[$key] = $path;
        }

        return array_slice($normalized, 0, 200, true);
    }

    /**
     * @return list<string>
     */
    private static function normalizePromoProducts(mixed $products): array
    {
        if (! is_array($products)) {
            return [];
        }

        $normalized = [];

        foreach ($products as $product) {
            if (! is_string($product)) {
                continue;
            }

            $product = trim($product);

            if ($product === '' || mb_strlen($product) > 120) {
                continue;
            }

            if (preg_match('/^(cgNet|ftth|cg):.+$/', $product) !== 1) {
                continue;
            }

            $normalized[$product] = true;
        }

        return array_slice(array_keys($normalized), 0, 200);
    }

    public static function storagePathFromPublicValue(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $text = trim($value);

        if ($text === '') {
            return '';
        }

        $path = parse_url($text, PHP_URL_PATH);

        if (is_string($path) && str_starts_with($path, '/storage/')) {
            return mb_substr(ltrim(substr($path, strlen('/storage/')), '/'), 0, 2048);
        }

        if (! str_contains($text, '://') && ! str_starts_with($text, '/')) {
            return mb_substr($text, 0, 2048);
        }

        return '';
    }

    private static function optionalText(mixed $value, int $max): string
    {
        if (! is_string($value)) {
            return '';
        }

        return mb_substr(trim($value), 0, $max);
    }

    private static function intValue(mixed $value, int $fallback, int $min, int $max): int
    {
        if (! is_numeric($value)) {
            return $fallback;
        }

        return max($min, min($max, (int) $value));
    }

    private static function boolValue(mixed $value, bool $fallback): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === 1 || $value === '1' || $value === 'true') {
            return true;
        }

        if ($value === 0 || $value === '0' || $value === 'false') {
            return false;
        }

        return $fallback;
    }

    private static function textValue(mixed $value, string $fallback, int $max): string
    {
        if (! is_string($value)) {
            return $fallback;
        }

        $text = trim($value);

        return $text === '' ? $fallback : mb_substr($text, 0, $max);
    }
}
