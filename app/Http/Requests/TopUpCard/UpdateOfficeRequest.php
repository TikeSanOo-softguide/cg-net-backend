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
            'cd.unique' => __('top_up_cards.validation.office_cd_unique'),
            'phone_num1.regex' => __('top_up_cards.validation.office_phone_invalid'),
            'phone_num2.regex' => __('top_up_cards.validation.office_phone_invalid'),
            'phone_num3.regex' => __('top_up_cards.validation.office_phone_invalid'),
        ];
    }
}
