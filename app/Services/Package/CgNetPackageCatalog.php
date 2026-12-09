<?php

namespace App\Services\Package;

use App\Models\CgNetProduct;

class CgNetPackageCatalog
{
    /**
     * @return list<CgNetProduct>
     */
    public function productsForManagement(): array
    {
        return CgNetProduct::query()
            ->orderByRaw("case type when 'FTTH' then 0 when 'CG' then 1 else 2 end")
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->all();
    }
}
