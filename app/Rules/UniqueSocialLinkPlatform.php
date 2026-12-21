<?php

namespace App\Rules;

use App\Models\SocialLink;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

class UniqueSocialLinkPlatform implements ValidationRule
{
    public function __construct(private readonly ?int $ignoreId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $normalizedPlatform = self::normalize($value);

        $exists = SocialLink::query()
            ->when($this->ignoreId !== null, fn ($query) => $query->whereKeyNot($this->ignoreId))
            ->pluck('platform')
            ->contains(fn (string $platform) => self::normalize($platform) === $normalizedPlatform);

        if ($exists) {
            $fail(__('cms.contact.validation.platform_unique'));
        }
    }

    private static function normalize(string $platform): string
    {
        return Str::lower(preg_replace('/[^\p{L}\p{N}]+/u', '', $platform) ?? $platform);
    }
}
