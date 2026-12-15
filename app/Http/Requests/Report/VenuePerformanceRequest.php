<?php

namespace App\Http\Requests\Report;

use App\DTOs\Report\VenuePerformanceFilters;
use Illuminate\Foundation\Http\FormRequest;

class VenuePerformanceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'month' => ['nullable', 'integer', 'between:1,12', 'required_with:year'],
            'year' => ['nullable', 'integer', 'between:2000,2100', 'required_with:month'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    public function toDto(): VenuePerformanceFilters
    {
        return VenuePerformanceFilters::fromRequest($this->validated());
    }
}
