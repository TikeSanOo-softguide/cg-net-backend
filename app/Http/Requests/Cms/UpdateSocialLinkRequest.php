<?php

namespace App\Http\Requests\Cms;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSocialLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'platform.required' => __('cms.contact.validation.platform_required'),
            'platform.string' => __('cms.contact.validation.platform_string'),
            'platform.max' => __('cms.contact.validation.platform_max'),
            'url.required' => __('cms.contact.validation.url_required'),
            'url.string' => __('cms.contact.validation.url_string'),
            'url.url' => __('cms.contact.validation.url_invalid'),
            'url.max' => __('cms.contact.validation.url_max'),
            'is_active.boolean' => __('cms.contact.validation.is_active_boolean'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'platform' => ['required', 'string', 'max:50'],
            'url' => ['required', 'string', 'url:http,https', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
