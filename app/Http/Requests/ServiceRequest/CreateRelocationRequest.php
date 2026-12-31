<?php

namespace App\Http\Requests\ServiceRequest;

use App\Models\RelocationRequest;
use Illuminate\Validation\Rule;
use App\Support\PhoneNumber;
class CreateRelocationRequest extends CreateServiceRequest
{
    protected function requestModel(): string
    {
        return RelocationRequest::class;
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (!$this->exists('contact_phone')) {
            return;
        }

        $this->merge([
            'contact_phone' => PhoneNumber::normalizeLeniently($this->input('contact_phone')),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'broadband_account_number' => [
                'required',
                'string',
                'max:32',
                Rule::exists('users', 'broadband_account_number')->where('id', $this->user()->id),
            ],
            'contact_name' => ['required', 'string', 'max:30'],
            'current_address' => ['required', 'string', 'max:255'],
            'new_address' => ['required', 'string', 'max:255'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180', 'decimal:0,7'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90', 'decimal:0,7'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000', 'decimal:0,2'],
            'captured_at' => ['nullable', 'date'],
            'location_source' => ['nullable', 'string', 'in:current,custom'],
            'location_description' => ['nullable', 'string', 'max:255'],
            'preferred_date' => ['nullable', 'date'],
            'contact_phone' => ['required', 'string', 'max:16', 'regex:' . PhoneNumber::SUPPORTED_PATTERN],
            'details' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'contact_phone.regex' => __('customers.validation.phone_invalid'),
        ];
    }
}
