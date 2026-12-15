<?php

namespace App\Http\Requests\Court;

use App\DTOs\Court\CourtFilters;
use App\Http\Requests\Concerns\DecodesPublicIds;
use App\Models\Venue;
use Illuminate\Foundation\Http\FormRequest;

class CourtListRequest extends FormRequest
{
    use DecodesPublicIds;

    protected function publicIds(): array
    {
        return ['venue_id' => Venue::class];
    }

    public function rules(): array
    {
        return [
            'venue_id' => ['nullable', 'integer', 'exists:venues,id'],
            'bookable' => ['nullable', 'in:1,0,true,false'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    public function toDto(): CourtFilters
    {
        return CourtFilters::fromRequest($this->validated());
    }
}
