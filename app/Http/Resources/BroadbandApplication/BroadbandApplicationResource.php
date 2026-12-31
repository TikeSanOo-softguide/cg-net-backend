<?php

namespace App\Http\Resources\BroadbandApplication;

use App\Support\StoresPublicImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BroadbandApplicationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'contact_name' => $this->contact_name,
            'service_type' => $this->service_type,
            'ticket_number' => $this->ticket_number,
            'package_detail' => $this->resource->getAttribute('response_package_detail') ?? $this->package_detail,
            'image_url' => StoresPublicImage::url($this->image_url),
            'quantity' => $this->quantity,
            'longitude' => $this->longitude,
            'latitude' => $this->latitude,
            'accuracy' => $this->accuracy,
            'captured_at' => $this->captured_at,
            'address' => $this->address,
            'contact_phone' => $this->contact_phone,
            'note' => $this->note,
            'status' => $this->status?->value,
            'admin_id' => $this->admin_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
