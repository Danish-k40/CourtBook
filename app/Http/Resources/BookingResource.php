<?php

namespace App\Http\Resources;

use App\Models\Booking;
use App\Support\Time;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Booking */
class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'status' => $this->status->value,
            'booking_date' => $this->booking_date,
            'start_time' => Time::short($this->start_time),
            'end_time' => Time::short($this->end_time),
            'duration_minutes' => Time::minutesBetween($this->start_time, $this->end_time),
            'court' => ['id' => $this->court->public_id, 'name' => $this->court->name],
            'venue' => ['id' => $this->court->venue->public_id, 'name' => $this->court->venue->name, 'timezone' => $this->court->venue->timezone],
            'user' => UserResource::make($this->user),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
