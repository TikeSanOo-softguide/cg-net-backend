<?php

namespace App\Http\Requests\TopUpCard;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOfficeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('top-up-cards.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'name_en' => ['required', 'string', 'max:50'],
            'name_mm' => ['required', 'string', 'max:50'],
            'name_zh' => ['required', 'string', 'max:50'],
            'cd' => [
                'required',
                'regex:/^\d{2}$/',
                Rule::unique('offices', 'cd')->whereNull('deleted_at')->ignore($this->route('office')),
            ],
            'address_en' => ['required', 'string', 'max:255'],
            'address_mm' => ['required', 'string', 'max:255'],
            'address_zh' => ['required', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'decimal:0,7'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'decimal:0,7'],
            'phone_num1' => ['required', 'string', 'max:16', 'regex:/^(?:\+?95-?9|09)-?[2-9](?:-?[0-9]){7,10}$/'],
            'phone_num2' => ['nullable', 'string', 'max:16', 'regex:/^(?:\+?95-?9|09)-?[2-9](?:-?[0-9]){7,10}$/'],
            'phone_num3' => ['nullable', 'string', 'max:16', 'regex:/^(?:\+?95-?9|09)-?[2-9](?:-?[0-9]){7,10}$/'],
            'telegram_link' => ['nullable', 'url:http,https', 'max:255'],
            'wechat_link' => ['nullable', 'url:http,https,weixin', 'max:255'],
            'viber_link' => ['nullable', 'url:http,https,viber', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'name_en.required' => __('top_up_cards.validation.office_name_en_required'),
            'name_mm.required' => __('top_up_cards.validation.office_name_mm_required'),
            'name_zh.required' => __('top_up_cards.validation.office_name_zh_required'),
            'address_en.required' => __('top_up_cards.validation.office_address_en_required'),
            'address_mm.required' => __('top_up_cards.validation.office_address_mm_required'),
            'address_zh.required' => __('top_up_cards.validation.office_address_zh_required'),
            'cd.unique' => __('top_up_cards.validation.office_cd_unique'),
            'phone_num1.regex' => __('top_up_cards.validation.office_phone_invalid'),
            'phone_num2.regex' => __('top_up_cards.validation.office_phone_invalid'),
            'phone_num3.regex' => __('top_up_cards.validation.office_phone_invalid'),
            'latitude.between' => __('regions.validation.latitude_between'),
            'latitude.decimal' => __('regions.validation.latitude_decimal'),
            'latitude.numeric' => __('regions.validation.latitude_between'),
            'longitude.between' => __('regions.validation.longitude_between'),
            'longitude.decimal' => __('regions.validation.longitude_decimal'),
            'longitude.numeric' => __('regions.validation.longitude_between'),
        ];
    }
}
