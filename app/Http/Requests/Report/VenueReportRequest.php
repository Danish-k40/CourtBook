<?php

namespace App\Http\Requests\Report;

use App\DTOs\Report\VenueReportFilters;
use App\Http\Requests\Concerns\DecodesPublicIds;
use App\Models\Venue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VenueReportRequest extends FormRequest
{
    use DecodesPublicIds;

    protected function publicIds(): array
    {
        return ['venue_id' => Venue::class];
    }

    public function rules(): array
    {
        return [
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2000,2100', 'required_with:month'],
            'venue_id' => ['nullable', 'integer', 'exists:venues,id'],
            'min_count' => ['nullable', 'integer', 'min:0'],
            'max_count' => ['nullable', 'integer', 'min:0', Rule::when($this->filled('min_count'), 'gte:min_count')],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'sort_by' => ['nullable', Rule::in(['booking_count', 'name', 'id'])],
            'sort_dir' => ['nullable', Rule::in(['asc', 'desc'])],
            'top_n' => ['nullable', 'integer', 'between:1,50'],
        ];
    }

    public function messages(): array
    {
        return [
            'year.required_with' => 'The year is required when month is present.',
            'max_count.gte' => 'The max_count must be greater than or equal to min_count.',
        ];
    }

    public function toDto(): VenueReportFilters
    {
        return VenueReportFilters::fromRequest($this->validated());
    }
}
