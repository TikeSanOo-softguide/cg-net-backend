<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[
    Fillable([
        'package_card_template_id',
        'cg_net_product_id',
        'image_path',
        'is_promo',
    ]),
]
class PackageCardTemplateProduct extends Model
{
    protected function casts(): array
    {
        return [
            'is_promo' => 'boolean',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(PackageCardTemplate::class, 'package_card_template_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(CgNetProduct::class, 'cg_net_product_id');
    }
}
