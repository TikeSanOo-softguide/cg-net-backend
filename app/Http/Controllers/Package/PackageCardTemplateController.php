<?php

namespace App\Http\Controllers\Package;

use App\Enums\ActivityLogEvent;
use App\Enums\ActivityLogName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Package\StorePackageCardTemplateRequest;
use App\Http\Requests\Package\UpdatePackageCardTemplateRequest;
use App\Models\CgNetProduct;
use App\Models\PackageCardTemplate;
use App\Models\PackageCardTemplateProduct;
use App\Services\Package\CgNetPackageCatalog;
use App\Support\PackageCardTemplateDesign;
use App\Support\StoresPublicImage;
use Database\Seeders\PackageCardTemplateSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PackageCardTemplateController extends Controller
{
    public function index(CgNetPackageCatalog $catalog): Response
    {
        if (PackageCardTemplate::query()->doesntExist()) {
            app(PackageCardTemplateSeeder::class)->run();
        }

        return Inertia::render('Package/CardTemplates', [
            'templates' => PackageCardTemplate::query()
                ->with(['productItems.product'])
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get()
                ->map(fn (PackageCardTemplate $template): array => $this->payload($template))
                ->values(),
            'fontLimits' => PackageCardTemplateDesign::fontLimits(),
            'layoutLimits' => PackageCardTemplateDesign::layoutLimits(),
            'variants' => PackageCardTemplateDesign::VARIANTS,
            'promoPositions' => PackageCardTemplateDesign::PROMO_POSITIONS,
            'defaults' => [
                'classic' => PackageCardTemplateDesign::defaults('classic'),
                'highlight' => PackageCardTemplateDesign::defaults('highlight'),
            ],
            'catalogs' => $catalog->productsForPreview(),
        ]);
    }

    public function store(StorePackageCardTemplateRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $key = $this->uniqueKey($validated['key'] ?? $validated['name']);

        $template = DB::transaction(function () use ($request, $validated, $key): PackageCardTemplate {
            if ($validated['is_default']) {
                PackageCardTemplate::query()->update(['is_default' => false]);
            }

            $design = $this->applyPageBackground($validated['design'], $request->file('page_background'), false, '');

            $template = PackageCardTemplate::query()->create([
                'key' => $key,
                'name' => trim($validated['name']),
                'is_active' => $validated['is_active'],
                'is_default' => $validated['is_default'] || PackageCardTemplate::query()->doesntExist(),
                'design' => $this->storageDesign($design),
            ]);

            $this->syncProductItems(
                $template,
                $design,
                $request->file('card_images'),
                $validated['remove_card_images'] ?? [],
                ($design['layout']['variant'] ?? 'classic') === 'highlight',
            );

            return $template;
        });

        activity(ActivityLogName::Package->value)
            ->causedBy($request->user())
            ->performedOn($template)
            ->event(ActivityLogEvent::Created->value)
            ->log('package_card_template_created');

        return redirect()
            ->route('packages.card-templates.index', ['template' => $template->id])
            ->with('success', 'packages.card_templates.created');
    }

    public function update(UpdatePackageCardTemplateRequest $request, PackageCardTemplate $template): RedirectResponse
    {
        $validated = $request->validated();

        if ($template->is_default && ! $validated['is_default']) {
            throw ValidationException::withMessages([
                'is_default' => 'packages.card_templates.default_required',
            ]);
        }

        if ($template->is_default && ! $validated['is_active']) {
            throw ValidationException::withMessages([
                'is_active' => 'packages.card_templates.default_must_be_active',
            ]);
        }

        DB::transaction(function () use ($request, $template, $validated): void {
            if ($validated['is_default']) {
                PackageCardTemplate::query()->whereKeyNot($template->id)->update(['is_default' => false]);
            }

            $previousDesign = $template->normalizedDesign();
            $previousPath = PackageCardTemplateDesign::storagePathFromPublicValue(
                $previousDesign['layout']['pageBackgroundUrl'] ?? '',
            );
            $design = $this->applyPageBackground(
                $validated['design'],
                $request->file('page_background'),
                (bool) ($validated['remove_page_background'] ?? false),
                $previousPath,
            );

            $template->update([
                'key' => $validated['key'],
                'name' => trim($validated['name']),
                'is_active' => $validated['is_active'],
                'is_default' => $validated['is_default'] || $template->is_default,
                'design' => $this->storageDesign($design),
            ]);

            $this->syncProductItems(
                $template,
                $design,
                $request->file('card_images'),
                $validated['remove_card_images'] ?? [],
                ($design['layout']['variant'] ?? 'classic') === 'highlight',
            );
        });

        activity(ActivityLogName::Package->value)
            ->causedBy($request->user())
            ->performedOn($template)
            ->event(ActivityLogEvent::Updated->value)
            ->log('package_card_template_updated');

        return back()->with('success', 'packages.card_templates.updated');
    }

    public function destroy(PackageCardTemplate $template): RedirectResponse
    {
        if ($template->is_default) {
            throw ValidationException::withMessages([
                'template' => 'packages.card_templates.cannot_delete_default',
            ]);
        }

        $design = $template->normalizedDesign();
        $path = PackageCardTemplateDesign::storagePathFromPublicValue(
            $design['layout']['pageBackgroundUrl'] ?? '',
        );
        StoresPublicImage::delete($path !== '' ? $path : null);

        foreach ($template->productItems()->get() as $item) {
            if (is_string($item->image_path) && $item->image_path !== '') {
                StoresPublicImage::delete($item->image_path);
            }
        }

        $template->productItems()->delete();
        $template->delete();

        activity(ActivityLogName::Package->value)
            ->causedBy(request()->user())
            ->event(ActivityLogEvent::Deleted->value)
            ->log('package_card_template_deleted');

        return redirect()
            ->route('packages.card-templates.index')
            ->with('success', 'packages.card_templates.deleted');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PackageCardTemplate $template): array
    {
        $template->loadMissing('productItems.product');
        $design = $this->publicDesign($template->normalizedDesign());
        $highlight = $design['layout']['variant'] === 'highlight';
        $cardImages = [];
        $promoProducts = [];

        foreach ($template->productItems as $item) {
            $product = $item->product;

            if (! $product instanceof CgNetProduct) {
                continue;
            }

            $key = $this->productKey($product);

            if (! $highlight && $item->is_promo) {
                $promoProducts[] = $key;
            }

            if ($highlight && is_string($item->image_path) && $item->image_path !== '') {
                $url = StoresPublicImage::url($item->image_path);

                if (is_string($url) && $url !== '') {
                    $cardImages[$key] = $url;
                }
            }
        }

        $design['cardImages'] = $cardImages;
        if (! $highlight) {
            $design['promoProducts'] = $promoProducts;
        }

        return [
            'id' => $template->id,
            'key' => $template->key,
            'name' => $template->name,
            'is_active' => $template->is_active,
            'is_default' => $template->is_default,
            'design' => $design,
        ];
    }

    /**
     * @param  array<string, mixed>  $design
     * @return array<string, mixed>
     */
    private function publicDesign(array $design): array
    {
        $path = PackageCardTemplateDesign::storagePathFromPublicValue($design['layout']['pageBackgroundUrl'] ?? '');
        $design['layout']['pageBackgroundUrl'] = $path !== '' ? StoresPublicImage::url($path) : '';

        return $design;
    }

    /**
     * Product image/promo data lives in the relation table, not in design JSON.
     *
     * @param  array<string, mixed>  $design
     * @return array<string, mixed>
     */
    private function storageDesign(array $design): array
    {
        $normalized = PackageCardTemplateDesign::normalize($design);
        if ($normalized['layout']['variant'] === 'highlight') {
            unset($normalized['cardImages']);

            return $normalized;
        }

        $normalized['cardImages'] = [];
        $normalized['promoProducts'] = [];

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $design
     * @return array<string, mixed>
     */
    private function applyPageBackground(
        array $design,
        mixed $file,
        bool $remove,
        string $previousPath,
    ): array {
        $incoming = PackageCardTemplateDesign::storagePathFromPublicValue($design['layout']['pageBackgroundUrl'] ?? '');
        $current = $incoming !== '' ? $incoming : $previousPath;

        if ($file instanceof UploadedFile) {
            $design['layout']['pageBackgroundUrl'] = StoresPublicImage::store(
                $file,
                'package-card-templates',
                $current !== '' ? $current : null,
            );

            return $design;
        }

        if ($remove) {
            StoresPublicImage::delete($current !== '' ? $current : null);
            $design['layout']['pageBackgroundUrl'] = '';

            return $design;
        }

        $design['layout']['pageBackgroundUrl'] = $current;

        return $design;
    }

    /**
     * @param  array<string, mixed>  $design
     */
    private function syncProductItems(
        PackageCardTemplate $template,
        array $design,
        mixed $files,
        mixed $removeKeys,
        bool $highlight,
    ): void {
        $incomingImages = is_array($design['cardImages'] ?? null) ? $design['cardImages'] : [];
        $promoKeys = [];

        foreach (! $highlight && is_array($design['promoProducts'] ?? null) ? $design['promoProducts'] : [] as $key) {
            if (is_string($key) && preg_match('/^(cgNet|ftth|cg):.+$/', $key) === 1) {
                $promoKeys[$key] = true;
            }
        }

        $remove = [];

        if (is_array($removeKeys)) {
            foreach ($removeKeys as $key) {
                if (is_string($key) && preg_match('/^(cgNet|ftth|cg):.+$/', $key) === 1) {
                    $remove[$key] = true;
                }
            }
        }

        $uploads = [];

        if (is_array($files)) {
            foreach ($files as $key => $file) {
                if (is_string($key) && $file instanceof UploadedFile && preg_match('/^(cgNet|ftth|cg):.+$/', $key) === 1) {
                    $uploads[$key] = $file;
                    unset($remove[$key]);
                }
            }
        }

        $existing = $template->productItems()->with('product')->get()->keyBy('cg_net_product_id');
        $existingKeyByProductId = [];

        foreach ($existing as $productId => $item) {
            if ($item->product instanceof CgNetProduct) {
                $existingKeyByProductId[(int) $productId] = $this->productKey($item->product);
            }
        }

        $allKeys = array_values(array_unique(array_filter(array_merge(
            array_values($existingKeyByProductId),
            array_keys($incomingImages),
            array_keys($uploads),
            array_keys($remove),
            array_keys($promoKeys),
        ), fn (mixed $key): bool => is_string($key))));
        $productsByKey = $this->productsByKey($allKeys);
        $desiredImages = [];

        if ($highlight) {
            foreach ($existing as $productId => $item) {
                $productId = (int) $productId;
                $key = $existingKeyByProductId[$productId] ?? null;
                $previous = is_string($item->image_path) && $item->image_path !== '' ? $item->image_path : null;

                if ($key === null) {
                    StoresPublicImage::delete($previous);

                    continue;
                }

                if (isset($uploads[$key])) {
                    if (isset($productsByKey[$key])) {
                        $desiredImages[$productId] = StoresPublicImage::store(
                            $uploads[$key],
                            'package-card-templates/cards',
                            $previous,
                        );
                    } else {
                        StoresPublicImage::delete($previous);
                    }

                    continue;
                }

                if (isset($remove[$key])) {
                    StoresPublicImage::delete($previous);

                    continue;
                }

                if (array_key_exists($key, $incomingImages)) {
                    $incomingPath = PackageCardTemplateDesign::storagePathFromPublicValue($incomingImages[$key]);

                    if ($incomingPath !== '' && $incomingPath !== $previous) {
                        StoresPublicImage::delete($previous);
                        $desiredImages[$productId] = $incomingPath;
                    } elseif ($incomingPath !== '') {
                        $desiredImages[$productId] = $previous;
                    } else {
                        StoresPublicImage::delete($previous);
                    }

                    continue;
                }

                if ($previous !== null) {
                    $desiredImages[$productId] = $previous;
                }
            }

            foreach ($uploads as $key => $file) {
                $product = $productsByKey[$key] ?? null;

                if (! $product instanceof CgNetProduct || isset($existing[$product->id]) || isset($desiredImages[$product->id])) {
                    continue;
                }

                $desiredImages[$product->id] = StoresPublicImage::store($file, 'package-card-templates/cards');
            }

            foreach ($incomingImages as $key => $value) {
                $product = $productsByKey[$key] ?? null;

                if (
                    ! $product instanceof CgNetProduct
                    || isset($existing[$product->id])
                    || isset($uploads[$key])
                    || isset($remove[$key])
                    || isset($desiredImages[$product->id])
                ) {
                    continue;
                }

                $path = PackageCardTemplateDesign::storagePathFromPublicValue($value);

                if ($path !== '') {
                    $desiredImages[$product->id] = $path;
                }
            }
        } else {
            foreach ($existing as $item) {
                if (is_string($item->image_path) && $item->image_path !== '') {
                    StoresPublicImage::delete($item->image_path);
                }
            }
        }

        $promoProductIds = [];

        foreach (array_keys($promoKeys) as $key) {
            $product = $productsByKey[$key] ?? null;

            if ($product instanceof CgNetProduct) {
                $promoProductIds[$product->id] = true;
            }
        }

        $desiredProductIds = array_values(array_unique(array_map('intval', array_merge(
            array_keys($desiredImages),
            array_keys($promoProductIds),
        ))));

        foreach ($existing as $productId => $item) {
            if (! in_array((int) $productId, $desiredProductIds, true)) {
                $item->delete();
            }
        }

        foreach ($desiredProductIds as $productId) {
            $imagePath = $highlight ? ($desiredImages[$productId] ?? null) : null;
            $isPromo = isset($promoProductIds[$productId]);

            if ($imagePath === null && ! $isPromo) {
                continue;
            }

            PackageCardTemplateProduct::query()->updateOrCreate(
                [
                    'package_card_template_id' => $template->id,
                    'cg_net_product_id' => $productId,
                ],
                [
                    'image_path' => $imagePath,
                    'is_promo' => $isPromo,
                ],
            );
        }
    }

    private function productKey(CgNetProduct $product): string
    {
        $catalog = match ($product->type) {
            'FTTH' => 'ftth',
            'CG', 'CG Router' => 'cg',
            default => 'cgNet',
        };

        return $catalog.':'.$product->product_id;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, CgNetProduct>
     */
    private function productsByKey(array $keys): array
    {
        $productIds = [];

        foreach ($keys as $key) {
            if (preg_match('/^(cgNet|ftth|cg):(.+)$/', $key, $matches) === 1) {
                $productIds[] = $matches[2];
            }
        }

        if ($productIds === []) {
            return [];
        }

        $result = [];

        foreach (CgNetProduct::query()->whereIn('product_id', array_values(array_unique($productIds)))->get() as $product) {
            $result[$this->productKey($product)] = $product;
        }

        return $result;
    }

    private function uniqueKey(string $value): string
    {
        $base = Str::slug($value);
        $base = $base !== '' ? $base : 'template';
        $key = $base;
        $suffix = 2;

        while (PackageCardTemplate::query()->where('key', $key)->exists()) {
            $key = $base.'-'.$suffix;
            $suffix++;
        }

        return $key;
    }
}
