<?php

namespace App\Http\Resources;

use App\Models\Court;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Court */
class CourtResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'is_active' => $this->is_active,
            'bookable' => $this->is_active && $this->venue->is_active,
            'venue' => VenueResource::make($this->venue),
        ];
    }
}
