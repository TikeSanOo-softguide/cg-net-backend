<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['code', 'name_en', 'name_my', 'name_zh', 'sort_order'])]
class FailureType extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    /**
     * @param  Builder<FailureType>  $query
     * @return Builder<FailureType>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
