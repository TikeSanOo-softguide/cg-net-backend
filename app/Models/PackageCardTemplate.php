<?php

namespace App\Models;

use App\Support\PackageCardTemplateDesign;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[
    Fillable([
        'key',
        'name',
        'is_active',
        'is_default',
        'design',
    ]),
]
class PackageCardTemplate extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'design' => 'array',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function normalizedDesign(): array
    {
        return PackageCardTemplateDesign::normalize(is_array($this->design) ? $this->design : []);
    }

    public function productItems(): HasMany
    {
        return $this->hasMany(PackageCardTemplateProduct::class)->orderBy('id');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(CgNetProduct::class, 'package_card_template_products')
            ->using(PackageCardTemplateProduct::class)
            ->withPivot(['image_path', 'is_promo'])
            ->withTimestamps();
    }
}
