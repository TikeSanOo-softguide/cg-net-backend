<?php

namespace App\Models;

use App\Enums\FailureType;
use App\Enums\RequestStatus;
use Database\Factories\FailureReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[
    Fillable([
        'user_id',
        'service_type',
        'broadband_account_number',
        'failure_type',
        'description',
        'contact_name',
        'contact_phone',
        'ticket_number',
        'status',
        'admin_id',
        'custom_answers',
    ]),
]
class FailureReport extends Model
{
    /** @use HasFactory<FailureReportFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'failure_type' => FailureType::class,
            'status' => RequestStatus::class,
            'custom_answers' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(FailurePhoto::class);
    }
}
