<?php

namespace App\Http\Requests\Cms;

use App\Enums\SocialLinkPlatform;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSocialLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $platform = $this->input('platform');
        if (is_string($platform)) {
            $this->merge(['platform' => trim($platform)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'platform' => [
                'required',
                'string',
                Rule::in(SocialLinkPlatform::values()),
                Rule::unique('social_links', 'platform')->whereNull('deleted_at'),
            ],
            'url' => ['required', 'string', 'url:http,https', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
