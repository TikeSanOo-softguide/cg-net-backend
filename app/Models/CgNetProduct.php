<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[
    Fillable([
        'type',
        'product_id',
        'product_name',
        'product_name_en',
        'product_name_my',
        'product_name_zh',
        'product_price',
        'month_cycle',
        'month_cycle_unit',
        'product_line',
        'product_line_en',
        'product_line_my',
        'product_line_zh',
        'product_speed',
        'total_data',
        'installation_fee',
        'display_color',
        'is_active',
        'is_special',
        'is_available',
        'sort_order',
        'last_synced_at',
    ]),
]
class CgNetProduct extends Model
{
    protected $table = 'cg_net_products';

    protected function casts(): array
    {
        return [
            'product_price' => 'decimal:2',
            'installation_fee' => 'decimal:2',
            'is_active' => 'boolean',
            'is_special' => 'boolean',
            'is_available' => 'boolean',
            'sort_order' => 'integer',
            'last_synced_at' => 'datetime',
        ];
    }

    public function cardTemplateProducts(): HasMany
    {
        return $this->hasMany(PackageCardTemplateProduct::class, 'cg_net_product_id');
    }
}
