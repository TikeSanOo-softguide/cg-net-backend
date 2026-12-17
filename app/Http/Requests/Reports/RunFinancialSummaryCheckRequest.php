<?php

namespace App\Http\Requests\Reports;

use App\Enums\FinancialSummaryScanType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RunFinancialSummaryCheckRequest extends FormRequest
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
        $type = $this->string('type')->toString();

        return [
            'type' => ['required', Rule::in(array_column(FinancialSummaryScanType::cases(), 'value'))],
            'from' => [
                Rule::requiredIf($type === FinancialSummaryScanType::Range->value),
                'nullable',
                'date',
            ],
            'to' => [
                Rule::requiredIf($type === FinancialSummaryScanType::Range->value),
                'nullable',
                'date',
                'after:from',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->string('type')->toString() !== FinancialSummaryScanType::Range->value) {
                return;
            }

            $from = $this->date('from');
            $to = $this->date('to');

            if ($from === null || $to === null) {
                return;
            }

            if ($from->diffInDays($to) > 31) {
                $validator->errors()->add('to', __('financial_summary_report.validation.range_too_long'));
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => __('financial_summary_report.validation.type_required'),
            'type.in' => __('financial_summary_report.validation.type_invalid'),
            'from.required' => __('financial_summary_report.validation.from_required'),
            'to.required' => __('financial_summary_report.validation.to_required'),
            'to.after' => __('financial_summary_report.validation.to_after_from'),
        ];
    }
}
