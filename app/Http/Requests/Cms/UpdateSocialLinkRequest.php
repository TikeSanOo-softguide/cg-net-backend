<?php

namespace App\Http\Requests\Cms;

use App\Enums\SocialLinkPlatform;
use App\Models\SocialLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSocialLinkRequest extends FormRequest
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
        /** @var SocialLink $socialLink */
        $socialLink = $this->route('socialLink');

        return [
            'platform' => [
                'required',
                'string',
                Rule::in([...SocialLinkPlatform::values(), trim($socialLink->platform)]),
                Rule::unique('social_links', 'platform')->whereNull('deleted_at')->ignore($socialLink->id),
            ],
            'url' => ['required', 'string', 'url:http,https', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
