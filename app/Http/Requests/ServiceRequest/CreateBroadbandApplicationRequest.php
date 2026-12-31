<?php

namespace App\Http\Requests\ServiceRequest;

use App\Models\InstallationApplication;
use App\Support\PhoneNumber;
use Illuminate\Validation\Rule;

class CreateBroadbandApplicationRequest extends CreateServiceRequest
{
    protected function requestModel(): string
    {
        return InstallationApplication::class;
    }

    protected function pendingRequestColumn(): ?string
    {
        return null;
    }

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $packageDetail = $this->input('package_detail');

        if (
            is_array($packageDetail) &&
            (is_int($packageDetail['product_id'] ?? null) || is_float($packageDetail['product_id'] ?? null))
        ) {
            $packageDetail['product_id'] = (string) $packageDetail['product_id'];
        }

        $phone = $this->exists('contact_phone')
            ? PhoneNumber::normalizeLeniently($this->input('contact_phone'))
            : $this->input('contact_phone');

        $this->merge([
            'package_detail' => $packageDetail,
            'contact_phone' => $phone,
        ]);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'contact_name' => ['required', 'string', 'max:30'],
            'service_type' => ['required', 'string', 'in:FTTH,CG,CG Router'],
            'package_detail' => ['required', 'array'],
            'package_detail.product_id' => ['required', 'string', 'max:64'],
            'package_detail.product_name' => ['required', 'string', 'max:255'],
            'package_detail.product_line' => ['nullable', 'string', 'max:255'],
            'package_detail.product_speed' => ['nullable', 'string', 'max:64'],
            'package_detail.product_price' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'package_detail.installation_fee' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'package_detail.month_cycle' => ['required', 'integer', 'min:1'],
            'package_detail.month_cycle_unit' => ['nullable', 'string', 'max:32'],
            'package_detail.location_source' => ['nullable', 'string', 'in:current,custom'],
            'package_detail.location_description' => ['nullable', 'string', 'max:255'],
            'quantity' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180', 'decimal:0,7'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90', 'decimal:0,7'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000', 'decimal:0,2'],
            'captured_at' => ['nullable', 'date'],
            'address' => ['required', 'string', 'max:255'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'contact_phone' => ['required', 'string', 'max:16', 'regex:' . PhoneNumber::SUPPORTED_PATTERN],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'contact_phone.regex' => __('customers.validation.phone_invalid'),
        ];
    }
}
