<?php

namespace App\Http\Requests\Package;

use App\Support\PackageCardTemplateDesign;
use Illuminate\Foundation\Http\FormRequest;

class StorePackageCardTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $design = $this->input('design');

        if (is_array($design) && str_starts_with((string) $this->header('Content-Type'), 'multipart/form-data')) {
            $this->merge(['design' => PackageCardTemplateDesign::fillMultipartLists($design)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'key' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:package_card_templates,key'],
            'is_active' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
            'page_background' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
            'remove_page_background' => ['sometimes', 'boolean'],
            'card_images' => ['nullable', 'array', 'max:200'],
            'card_images.*' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
            'remove_card_images' => ['nullable', 'array', 'max:200'],
            'remove_card_images.*' => ['string', 'max:120', 'regex:/^(cgNet|ftth|cg):.+$/'],
            ...PackageCardTemplateDesign::rules($this->input('design.layout.variant') === 'highlight'),
        ];
    }
}
