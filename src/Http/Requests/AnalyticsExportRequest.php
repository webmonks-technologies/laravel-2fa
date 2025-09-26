<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnalyticsExportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('export-analytics') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'format' => ['required', Rule::in(['csv', 'excel', 'pdf'])],
            'type' => ['required', Rule::in(['overview', 'methods', 'geographic', 'security', 'providers'])],
            'start_date' => ['required', 'date', 'before:end_date'],
            'end_date' => ['required', 'date', 'after:start_date', 'before_or_equal:today'],
            'tenant_id' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'format.in' => 'Export format must be one of: csv, excel, pdf',
            'type.in' => 'Export type must be one of: overview, methods, geographic, security, providers',
            'start_date.before' => 'Start date must be before end date',
            'end_date.after' => 'End date must be after start date',
            'end_date.before_or_equal' => 'End date cannot be in the future',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $startDate = \Illuminate\Support\Carbon::parse($this->start_date);
            $endDate = \Illuminate\Support\Carbon::parse($this->end_date);

            // Limit export range to 1 year
            if ($startDate->diffInDays($endDate) > 365) {
                $validator->errors()->add('date_range', 'Date range cannot exceed 365 days');
            }

            // Prevent exports of very recent data for performance
            if ($endDate->diffInMinutes(now()) < 5) {
                $validator->errors()->add('end_date', 'End date must be at least 5 minutes ago to ensure data consistency');
            }
        });
    }
}