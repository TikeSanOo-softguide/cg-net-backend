<?php

namespace App\Models;

use App\Enums\RequestStatus;
use Database\Factories\RelocationRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[
    Fillable([
        'user_id',
        'service_type',
        'broadband_account_number',
        'ticket_number',
        'contact_name',
        'current_address',
        'new_address',
        'image_url',
        'longitude',
        'latitude',
        'accuracy',
        'captured_at',
        'location_source',
        'location_description',
        'preferred_date',
        'contact_phone',
        'details',
        'status',
        'admin_id',
    ]),
]
class RelocationRequest extends Model
{
    /** @use HasFactory<RelocationRequestFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'preferred_date' => 'date',
            'accuracy' => 'decimal:2',
            'captured_at' => 'datetime',
            'status' => RequestStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }
}
