<?php

namespace App\Http\Controllers\Package;

use App\Enums\ActivityLogEvent;
use App\Enums\ActivityLogName;
use App\Http\Controllers\Controller;
use App\Models\CgNetProduct;
use App\Services\Package\CgNetPackageCatalog;
use App\Services\Package\CgNetPackageCatalogSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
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
        ]);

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
                'type' => $filters['type'] ?? 'all',
                'line' => $filters['line'] ?? 'all',
            ],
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
            ->event(ActivityLogEvent::Updated->value)
            ->log('cg_net_catalog_synced');

        return back()->with('success', 'packages.cg_net_catalog.synced');
    }

    public function update(Request $request, CgNetProduct $product): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
            'is_special' => ['required', 'boolean'],
            'product_name_en' => ['nullable', 'string', 'max:255'],
            'product_name_my' => ['nullable', 'string', 'max:255'],
            'product_name_zh' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'display_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $product->update($validated);

        activity(ActivityLogName::Package->value)
            ->causedBy($request->user())
            ->performedOn($product)
            ->event(ActivityLogEvent::Updated->value)
            ->log('cg_net_package_product_updated');

        return back()->with('success', 'packages.cg_net_catalog.updated');
    }
}
