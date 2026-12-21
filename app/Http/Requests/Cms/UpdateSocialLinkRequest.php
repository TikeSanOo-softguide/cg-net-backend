<?php

namespace App\Http\Requests\Cms;

use App\Models\SocialLink;
use App\Rules\UniqueSocialLinkPlatform;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSocialLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $socialLink = $this->route('socialLink');
        $ignoreId = $socialLink instanceof SocialLink ? $socialLink->getKey() : null;

        return [
            'platform' => ['required', 'string', 'max:50', new UniqueSocialLinkPlatform($ignoreId)],
            'url' => ['required', 'string', 'url:http,https', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
