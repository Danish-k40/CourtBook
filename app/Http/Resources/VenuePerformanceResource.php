<?php

namespace App\Http\Resources;

use App\Enums\VenueCategory;
use App\Models\Venue;
use App\Support\PublicId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VenuePerformanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'venue_id' => PublicId::encode(Venue::class, (int) $this->venue_id),
            'venue_name' => $this->venue_name,
            'booking_count' => (int) $this->booking_count,
            'category' => VenueCategory::fromCount((int) $this->booking_count)->value,
            'rank' => (int) $this->venue_rank,
        ];
    }
}
