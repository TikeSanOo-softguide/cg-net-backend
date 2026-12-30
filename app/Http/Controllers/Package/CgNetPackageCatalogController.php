<?php

namespace App\Http\Controllers\Package;

use App\Enums\ActivityLogEvent;
use App\Enums\ActivityLogName;
use App\Http\Controllers\Controller;
use App\Models\Addon;
use App\Models\CgNetProduct;
use App\Services\Package\CgNetPackageCatalog;
use App\Services\Package\CgNetPackageCatalogSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class CgNetPackageCatalogController extends Controller
{
    public function index(Request $request, CgNetPackageCatalog $catalog): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:191'],
            'type' => ['nullable', 'in:all,FTTH,CG,CG_NET'],
            'line' => ['nullable', 'string', 'max:191'],
            'visibility' => ['nullable', 'in:all,visible,hidden'],
            'special' => ['nullable', 'in:all,special,not_special'],
        ]);
        $type = $filters['type'] ?? 'all';

        return Inertia::render('Package/CgNetCatalog', [
            'products' => array_map(
                fn(CgNetProduct $product): array => [
                    'id' => $product->id,
                    'type' => $product->type,
                    'product_id' => $product->product_id,
                    'product_name' => $product->product_name,
                    'product_name_en' => $product->product_name_en,
                    'product_name_my' => $product->product_name_my,
                    'product_name_zh' => $product->product_name_zh,
                    'product_price' => (float) $product->product_price,
                    'month_cycle' => $product->month_cycle,
                    'month_cycle_unit' => $product->month_cycle_unit,
                    'product_line' => $product->product_line,
                    'product_line_en' => $product->product_line_en,
                    'product_line_my' => $product->product_line_my,
                    'product_line_zh' => $product->product_line_zh,
                    'product_speed' => $product->product_speed,
                    'total_data' => $product->total_data,
                    'installation_fee' =>
                        $product->installation_fee === null ? null : (float) $product->installation_fee,
                    'display_color' => $product->display_color,
                    'is_active' => $product->is_active,
                    'is_special' => $product->is_special,
                    'is_available' => $product->is_available,
                    'sort_order' => $product->sort_order,
                    'last_synced_at' => $product->last_synced_at?->toDateTimeString(),
                ],
                $catalog->productsForManagement(),
            ),
            'filters' => [
                'search' => trim($filters['search'] ?? ''),
                'type' => $type,
                'line' => $filters['line'] ?? 'all',
                'visibility' => $filters['visibility'] ?? 'all',
                'special' => $filters['special'] ?? 'all',
            ],
            'addons' => Addon::query()
                ->orderBy('name_en')
                ->get(['id', 'name_en', 'name_my', 'name_zh', 'price'])
                ->map(
                    fn(Addon $addon): array => [
                        'id' => $addon->id,
                        'name_en' => $addon->name_en,
                        'name_my' => $addon->name_my,
                        'name_zh' => $addon->name_zh,
                        'price' => (float) $addon->price,
                    ],
                )
                ->values()
                ->all(),
        ]);
    }

    public function sync(Request $request, CgNetPackageCatalogSync $sync): RedirectResponse
    {
        try {
            $sync->sync();
        } catch (RuntimeException $exception) {
            Log::warning('CG-Net provider catalogs could not be synchronized.', [
                'admin_id' => $request->user()->id,
                'error' => $exception->getMessage(),
            ]);

            return back()->with('error', 'packages.cg_net_catalog.sync_failed');
        }

        activity(ActivityLogName::Package->value)
            ->causedBy($request->user())
            ->event(ActivityLogEvent::Synced->value)
            ->log('package_catalog_synced');

        return back()->with('success', 'packages.cg_net_catalog.synced');
    }

    public function update(Request $request, CgNetProduct $product): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
            'is_special' => ['required', 'boolean'],
            'product_name_en' => ['nullable', 'string', 'max:100'],
            'product_name_my' => ['nullable', 'string', 'max:100'],
            'product_name_zh' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'display_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);
        $validated = $this->trimLocalizedNames($validated, ['product_name_en', 'product_name_my', 'product_name_zh']);

        $product->update($validated);

        activity(ActivityLogName::Package->value)
            ->causedBy($request->user())
            ->performedOn($product)
            ->event(ActivityLogEvent::Updated->value)
            ->withProperties(['product_id' => [$product->product_id]])
            ->log('package_updated');

        return back()->with('success', 'packages.cg_net_catalog.updated');
    }

    public function bulkUpdate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'products' => ['required_without:lines', 'array', 'min:1', 'max:500'],
            'products.*.id' => ['required', 'integer', 'distinct', 'exists:cg_net_products,id'],
            'products.*.is_active' => ['required', 'boolean'],
            'products.*.is_special' => ['required', 'boolean'],
            'products.*.product_name_en' => ['present', 'nullable', 'string', 'max:100'],
            'products.*.product_name_my' => ['present', 'nullable', 'string', 'max:100'],
            'products.*.product_name_zh' => ['present', 'nullable', 'string', 'max:100'],
            'products.*.sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'products.*.display_color' => ['present', 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'lines' => ['required_without:products', 'array', 'min:1', 'max:500'],
            'lines.*.line' => ['required', 'string', 'max:191', 'distinct'],
            'lines.*.product_line_en' => ['present', 'nullable', 'string', 'max:100'],
            'lines.*.product_line_my' => ['present', 'nullable', 'string', 'max:100'],
            'lines.*.product_line_zh' => ['present', 'nullable', 'string', 'max:100'],
        ]);
        $products = array_map(
            fn(array $product): array => $this->trimLocalizedNames($product, [
                'product_name_en',
                'product_name_my',
                'product_name_zh',
            ]),
            $validated['products'] ?? [],
        );
        $lines = array_map(
            fn(array $line): array => $this->trimLocalizedNames($line, [
                'product_line_en',
                'product_line_my',
                'product_line_zh',
            ]),
            $validated['lines'] ?? [],
        );

        $networkProductIds = DB::transaction(function () use ($products, $lines): array {
            if ($products !== []) {
                $this->bulkUpdateProducts($products);
            }

            $networkProductIds = [];

            if ($lines !== []) {
                $lineNames = array_column($lines, 'line');
                $lineProducts = CgNetProduct::query()
                    ->whereIn(DB::raw('TRIM(product_line)'), $lineNames)
                    ->get(['product_id', DB::raw('TRIM(product_line) as line')]);
                $existingLines = $lineProducts->pluck('line')->unique()->all();
                $missingLines = array_diff($lineNames, $existingLines);

                if ($missingLines !== []) {
                    throw ValidationException::withMessages([
                        'line' => 'packages.cg_net_catalog.line_not_found',
                    ]);
                }

                $networkProductIds = $lineProducts->pluck('product_id')->all();
                sort($networkProductIds, SORT_STRING);
                $this->bulkUpdateLines($lines);
            }

            return $networkProductIds;
        });

        if ($products !== []) {
            $productIds = CgNetProduct::query()
                ->whereIn('id', array_column($products, 'id'))
                ->pluck('product_id')
                ->all();
            sort($productIds, SORT_STRING);

            activity(ActivityLogName::Package->value)
                ->causedBy($request->user())
                ->event(ActivityLogEvent::BulkUpdated->value)
                ->withProperties(['product_id' => $productIds])
                ->log('package_bulk_updated');
        }

        if ($lines !== []) {
            activity(ActivityLogName::Network->value)
                ->causedBy($request->user())
                ->event(ActivityLogEvent::BulkUpdated->value)
                ->withProperties(['product_id' => $networkProductIds])
                ->log('network_bulk_updated');
        }

        if ($products !== [] && $lines !== []) {
            return back()
                ->with('success', 'packages.cg_net_catalog.updated')
                ->with('success_secondary', 'packages.cg_net_catalog.network_updated');
        }

        return back()->with(
            'success',
            $products !== [] ? 'packages.cg_net_catalog.updated' : 'packages.cg_net_catalog.network_updated',
        );
    }

    public function updateLine(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'line' => ['required', 'string', 'max:191'],
            'product_line_en' => ['nullable', 'string', 'max:100'],
            'product_line_my' => ['nullable', 'string', 'max:100'],
            'product_line_zh' => ['nullable', 'string', 'max:100'],
        ]);
        $validated = $this->trimLocalizedNames($validated, ['product_line_en', 'product_line_my', 'product_line_zh']);
        $line = trim($validated['line']);
        $products = CgNetProduct::query()->whereRaw('TRIM(product_line) = ?', [$line]);
        $productIds = $products->pluck('product_id')->all();
        sort($productIds, SORT_STRING);

        if ($productIds === []) {
            return back()->withErrors(['line' => 'packages.cg_net_catalog.line_not_found']);
        }

        $products->update([
            'product_line_en' => $validated['product_line_en'] ?? null,
            'product_line_my' => $validated['product_line_my'] ?? null,
            'product_line_zh' => $validated['product_line_zh'] ?? null,
        ]);

        activity(ActivityLogName::Network->value)
            ->causedBy($request->user())
            ->event(ActivityLogEvent::Updated->value)
            ->withProperties(['line' => $line, 'product_id' => $productIds])
            ->log('network_updated');

        return back()->with('success', 'packages.cg_net_catalog.network_updated');
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function trimLocalizedNames(array $values, array $fields): array
    {
        foreach ($fields as $field) {
            if (!array_key_exists($field, $values) || !is_string($values[$field])) {
                continue;
            }

            $trimmed = trim($values[$field]);
            $values[$field] = $trimmed === '' ? null : $trimmed;
        }

        return $values;
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     */
    private function bulkUpdateProducts(array $products): void
    {
        $fields = [
            'is_active',
            'is_special',
            'product_name_en',
            'product_name_my',
            'product_name_zh',
            'sort_order',
            'display_color',
        ];
        $grammar = DB::connection()->getQueryGrammar();
        $idColumn = $grammar->wrap('id');
        $bindings = [];
        $updates = [];

        foreach ($fields as $field) {
            $cases = [];

            foreach ($products as $product) {
                $cases[] = 'WHEN ? THEN ?';
                $bindings[] = $product['id'];
                $bindings[] = $product[$field];
            }

            $column = $grammar->wrap($field);
            $updates[] = "{$column} = CASE {$idColumn} " . implode(' ', $cases) . " ELSE {$column} END";
        }

        $updates[] = $grammar->wrap('updated_at') . ' = ?';
        $bindings[] = now()->toDateTimeString();
        $ids = array_column($products, 'id');
        $bindings = [...$bindings, ...$ids];
        $idPlaceholders = implode(', ', array_fill(0, count($ids), '?'));

        DB::update(
            'UPDATE ' .
                $grammar->wrapTable('cg_net_products') .
                ' SET ' .
                implode(', ', $updates) .
                " WHERE {$idColumn} IN ({$idPlaceholders})",
            $bindings,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function bulkUpdateLines(array $lines): void
    {
        $fields = ['product_line_en', 'product_line_my', 'product_line_zh'];
        $grammar = DB::connection()->getQueryGrammar();
        $lineColumn = 'TRIM(' . $grammar->wrap('product_line') . ')';
        $bindings = [];
        $updates = [];

        foreach ($fields as $field) {
            $cases = [];

            foreach ($lines as $line) {
                $cases[] = 'WHEN ? THEN ?';
                $bindings[] = $line['line'];
                $bindings[] = $line[$field];
            }

            $column = $grammar->wrap($field);
            $updates[] = "{$column} = CASE {$lineColumn} " . implode(' ', $cases) . " ELSE {$column} END";
        }

        $updates[] = $grammar->wrap('updated_at') . ' = ?';
        $bindings[] = now()->toDateTimeString();
        $lineNames = array_column($lines, 'line');
        $bindings = [...$bindings, ...$lineNames];
        $linePlaceholders = implode(', ', array_fill(0, count($lineNames), '?'));

        DB::update(
            'UPDATE ' .
                $grammar->wrapTable('cg_net_products') .
                ' SET ' .
                implode(', ', $updates) .
                " WHERE {$lineColumn} IN ({$linePlaceholders})",
            $bindings,
        );
    }
}
