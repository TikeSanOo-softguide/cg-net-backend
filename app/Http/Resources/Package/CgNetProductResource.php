<?php

namespace App\Http\Resources\Package;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CgNetProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'product_id' => $this->product_id,
            'product_name' => [
                'en' => $this->product_name_en ?? $this->product_name,
                'zh' => $this->product_name_zh ?? $this->product_name,
                'my' => $this->product_name_my ?? $this->product_name,
                'original' => $this->product_name,
            ],
            'product_price' => $this->product_price,
            'month_cycle' => $this->month_cycle,
            'month_cycle_unit' => $this->month_cycle_unit,
            'network_name' => [
                'en' => $this->product_line_en ?? $this->product_line,
                'zh' => $this->product_line_zh ?? $this->product_line,
                'my' => $this->product_line_my ?? $this->product_line,
                'original' => $this->product_line,
            ],
            'product_speed' => $this->product_speed,
            'total_data' => $this->total_data,
            'installation_fee' => $this->installation_fee,
            'display_color' => $this->display_color,
            'is_active' => $this->is_active,
            'is_special' => $this->is_special,
            'is_available' => $this->is_available,
            'sort_order' => $this->sort_order,
        ];
    }
}
