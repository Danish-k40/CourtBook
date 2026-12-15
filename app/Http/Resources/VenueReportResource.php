<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class VenueReportResource extends VenueResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + ['booking_count' => (int) $this->booking_count];
    }
}
