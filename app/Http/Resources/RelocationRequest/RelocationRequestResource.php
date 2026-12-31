<?php

namespace App\Http\Resources\RelocationRequest;

use App\Support\StoresPublicImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RelocationRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'service_type' => $this->service_type,
            'broadband_account_number' => $this->broadband_account_number,
            'ticket_number' => $this->ticket_number,
            'contact_name' => $this->contact_name,
            'current_address' => $this->current_address,
            'new_address' => $this->new_address,
            'image_url' => StoresPublicImage::url($this->image_url),
            'longitude' => $this->longitude,
            'latitude' => $this->latitude,
            'accuracy' => $this->accuracy,
            'captured_at' => $this->captured_at,
            'location_source' => $this->location_source,
            'location_description' => $this->location_description,
            'preferred_date' => $this->preferred_date?->toDateString(),
            'contact_phone' => $this->contact_phone,
            'details' => $this->details,
            'status' => $this->status?->value,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
