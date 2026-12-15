<?php

namespace App\Http\Requests\Booking;

use App\DTOs\Booking\CreateBookingData;
use App\Http\Requests\Concerns\DecodesPublicIds;
use App\Models\Court;
use Illuminate\Foundation\Http\FormRequest;

/** Input format only; booking business rules are enforced by BookingRuleValidator. */
class StoreBookingRequest extends FormRequest
{
    use DecodesPublicIds;

    protected function publicIds(): array
    {
        return ['court_id' => Court::class];
    }

    public function rules(): array
    {
        return [
            'court_id' => ['required', 'integer', 'exists:courts,id'],
            'booking_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ];
    }

    public function messages(): array
    {
        return [
            'booking_date.date_format' => 'The booking date must be in YYYY-MM-DD format.',
            'start_time.date_format' => 'The start time must be in 24h HH:MM format.',
            'end_time.date_format' => 'The end time must be in 24h HH:MM format.',
            'end_time.after' => 'The end time must be after the start time.',
        ];
    }

    public function court(): Court
    {
        return Court::with('venue')->findOrFail($this->validated('court_id'));
    }

    public function toDto(): CreateBookingData
    {
        return CreateBookingData::fromRequest($this->user()->id, $this->validated());
    }
}
