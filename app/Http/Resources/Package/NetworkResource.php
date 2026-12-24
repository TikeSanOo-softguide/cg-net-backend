<?php

namespace App\Http\Resources\Package;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NetworkResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'name' => [
                'en' => $this->name_en,
                'zh' => $this->name_zh,
                'my' => $this->name_my,
                'original' => $this->product_line ?? $this->name_en,
            ],
        ];
    }
}
