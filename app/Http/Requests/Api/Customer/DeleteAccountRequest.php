<?php

namespace App\Http\Requests\Api\Customer;

use Illuminate\Foundation\Http\FormRequest;

class DeleteAccountRequest extends FormRequest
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
            'password' => ['required', 'string', 'regex:/^\d{6}$/'],
            'challenge_id' => ['required', 'string', 'size:64'],
            'code' => ['required', 'digits:6'],
            'confirm' => ['accepted'],
        ];
    }
}
