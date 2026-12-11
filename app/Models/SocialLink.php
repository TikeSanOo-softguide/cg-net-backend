<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

#[Fillable([
    'platform',
    'url',
    'is_active',
    'created_by',
    'updated_by',
    'deleted_by',
])]
class SocialLink extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SocialLink $socialLink) {
            $socialLink->created_by = Auth::id();
        });

        static::updating(function (SocialLink $socialLink) {
            $socialLink->updated_by = Auth::id();
        });

        static::deleting(function (SocialLink $socialLink) {
            $socialLink->deleted_by = Auth::id();
            $socialLink->saveQuietly();
        });
    }
}
