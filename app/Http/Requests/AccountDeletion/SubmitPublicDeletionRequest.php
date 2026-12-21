<?php

namespace App\Http\Requests\AccountDeletion;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;

class SubmitPublicDeletionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        try {
            $this->merge(['phone' => PhoneNumber::normalize((string) $this->input('phone'))]);
        } catch (InvalidArgumentException) {
            // Validation below returns the localized unsupported-phone error.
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
        return [
            'phone' => ['required', 'string', 'regex:'.PhoneNumber::SUPPORTED_PATTERN],
            'challenge_id' => ['required', 'string', 'size:64'],
            'code' => ['required', 'digits:6'],
            'confirm' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.required' => 'account_deletion.phone_required',
            'phone.regex' => 'account_deletion.phone_unsupported',
            'challenge_id.required' => 'account_deletion.challenge_invalid',
            'challenge_id.size' => 'account_deletion.challenge_invalid',
            'code.required' => 'account_deletion.code_required',
            'code.digits' => 'account_deletion.code_digits',
            'confirm.accepted' => 'account_deletion.confirm_accepted',
        ];
    }
}
