<?php

namespace App\Policies;

use App\Models\Court;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class BookingPolicy
{
    /** A user may only book an active court that belongs to an active venue. */
    public function create(User $user, Court $court): Response
    {
        if (! $court->venue?->is_active) {
            return Response::deny('This venue is currently not accepting bookings.');
        }

        if (! $court->is_active) {
            return Response::deny('This court is currently not accepting bookings.');
        }

        return Response::allow();
    }
}
