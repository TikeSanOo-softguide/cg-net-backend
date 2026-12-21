<?php

namespace App\Http\Requests\Cms;

use App\Rules\UniqueSocialLinkPlatform;
use Illuminate\Foundation\Http\FormRequest;

class StoreSocialLinkRequest extends FormRequest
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
        return [
            'platform' => ['required', 'string', 'max:50', new UniqueSocialLinkPlatform],
            'url' => ['required', 'string', 'url:http,https', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
