<?php

namespace App\Http\Resources\ChangePasswordRequest;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChangePasswordRequestResource extends JsonResource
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
            'new_wifi_name' => $this->new_wifi_name,
            'new_password' => $this->new_password,
            'contact_name' => $this->contact_name,
            'contact_phone' => $this->contact_phone,
            'status' => $this->status?->value,
            'admin_id' => $this->admin_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
