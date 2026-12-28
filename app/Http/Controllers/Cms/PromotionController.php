<?php

namespace App\Http\Controllers\Cms;

use App\Enums\ActivityLogEvent;

use App\Enums\ActivityLogName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\StorePromotionRequest;
use App\Http\Requests\Cms\UpdatePromotionRequest;
use App\Models\Promotion;
use App\Support\CmsBulkDelete;
use App\Support\CmsListing;
use App\Support\StoresPublicImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PromotionController extends Controller
{
    public function index(Request $request): Response
    {
        $dateFilters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $status = $request->string('status')->toString();
        $today = today()->toDateString();
        $query = Promotion::query()
            ->when(
                $status === 'expired',
                fn($query) => $query->whereDate('end_date', '<', $today),
            )
            ->when(
                in_array($status, ['active', 'inactive'], true),
                function ($query) use ($status, $today): void {
                    $query
                        ->where('is_active', $status === 'active')
                        ->where(function ($query) use ($today): void {
                            $query->whereNull('end_date')->orWhereDate('end_date', '>=', $today);
                        });
                },
            )
            ->when(
                ($dateFilters['from'] ?? '') !== '',
                fn($query) => $query->whereDate('start_date', '>=', $dateFilters['from']),
            )
            ->when(
                ($dateFilters['to'] ?? '') !== '',
                fn($query) => $query->whereDate('end_date', '<=', $dateFilters['to']),
            );
        $listing = CmsListing::paginate(
            $request,
            $query,
            ['title_en', 'title_my', 'title_zh'],
            ['title_en', 'title_my', 'title_zh', 'start_date', 'end_date', 'created_at'],
        );

        return Inertia::render('Cms/promotion/Index', [
            'items' => $listing['paginator']->through(fn(Promotion $item) => $this->payload($item)),
            'filters' => [
                ...$listing['filters'],
                'from' => $dateFilters['from'] ?? '',
                'to' => $dateFilters['to'] ?? '',
            ],
            'basePath' => $this->promotionsBasePath(),
        ]);
    }

    public function create(): RedirectResponse
    {
        return back();
    }

    public function store(StorePromotionRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('image');

        if ($request->hasFile('image')) {
            $data['image_url'] = StoresPublicImage::store($request->file('image'), 'cms/promotions');
        } else {
            $data['image_url'] = null;
        }

        $promotion = Promotion::query()->create($data);

        activity(ActivityLogName::Promotion->value)
            ->causedBy($request->user())
            ->performedOn($promotion)
            ->event(ActivityLogEvent::Created->value)
            ->log('promotion_created');

        return back()->with('success', 'cms.promotions.created');
    }

    public function edit(Promotion $promotion): RedirectResponse
    {
        return back();
    }

    public function update(UpdatePromotionRequest $request, Promotion $promotion): RedirectResponse
    {
        $data = $request->safe()->except('image');

        if ($request->hasFile('image')) {
            $data['image_url'] = StoresPublicImage::store(
                $request->file('image'),
                'cms/promotions',
                $promotion->image_url,
            );
        } elseif (array_key_exists('image_url', $data) && !isset($data['image_url'])) {
            $data['image_url'] = null;
            StoresPublicImage::delete($promotion->image_url);
        } else {
            $data['image_url'] = $promotion->image_url;
        }

        $promotion->update($data);

        activity(ActivityLogName::Promotion->value)
            ->causedBy($request->user())
            ->performedOn($promotion)
            ->event(ActivityLogEvent::Updated->value)
            ->log('promotion_updated');

        return back()->with('success', 'cms.promotions.updated');
    }

    public function destroy(Request $request, Promotion $promotion): RedirectResponse
    {
        StoresPublicImage::delete($promotion->image_url);
        $promotion->delete();

        activity(ActivityLogName::Promotion->value)
            ->causedBy($request->user())
            ->performedOn($promotion)
            ->event(ActivityLogEvent::Deleted->value)
            ->log('promotion_deleted');

        return back()->with('success', 'cms.promotions.deleted');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        return CmsBulkDelete::run(
            $request,
            Promotion::query(),
            $this->promotionsIndexRoute(),
            'promotion_deleted',
            ActivityLogName::Promotion,
            beforeDelete: fn(Promotion $promotion) => StoresPublicImage::delete($promotion->image_url),
            redirectBack: true,
        );
    }

    private function promotionsIndexRoute(): string
    {
        return request()->routeIs('notifications.promotions.*')
            ? 'notifications.promotions.index'
            : 'cms.promotions.index';
    }

    private function promotionsBasePath(): string
    {
        return request()->routeIs('notifications.promotions.*') ? '/notifications/promotions' : '/cms/promotions';
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Promotion $promotion): array
    {
        return [
            'id' => $promotion->id,
            'title_en' => $promotion->title_en,
            'title_my' => $promotion->title_my,
            'title_zh' => $promotion->title_zh,
            'description_en' => $promotion->description_en,
            'description_my' => $promotion->description_my,
            'description_zh' => $promotion->description_zh,
            'start_date' => $promotion->start_date?->toDateString(),
            'end_date' => $promotion->end_date?->toDateString(),
            'is_active' => $promotion->is_active,
            'slug' => $promotion->slug,
            'image_url' => StoresPublicImage::url($promotion->image_url),
            'created_at' => $promotion->created_at?->toIso8601String(),
            'updated_at' => $promotion->updated_at?->toIso8601String(),
        ];
    }
}
