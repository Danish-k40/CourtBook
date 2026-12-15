<?php

namespace App\Http\Resources;

use App\Models\Venue;
use App\Support\Time;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Venue */
class VenueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'city' => $this->city,
            'address' => $this->address,
            'open_time' => Time::short($this->open_time),
            'close_time' => Time::short($this->close_time),
            'timezone' => $this->timezone,
            'is_active' => $this->is_active,
        ];
    }
}
