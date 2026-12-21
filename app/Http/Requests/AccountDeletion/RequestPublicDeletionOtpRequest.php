<?php

namespace App\Http\Requests\AccountDeletion;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;

class RequestPublicDeletionOtpRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        try {
            $this->merge(['phone' => PhoneNumber::normalize((string) $this->input('phone'))]);
        } catch (InvalidArgumentException) {
            // The validation rule below returns the localized public-page error.
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['phone' => ['required', 'string', 'regex:'.PhoneNumber::SUPPORTED_PATTERN]];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.required' => 'account_deletion.phone_required',
            'phone.regex' => 'account_deletion.phone_unsupported',
        ];
    }
}
