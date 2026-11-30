<?php

namespace App\Repositories;

use App\Models\Reservation;
use App\Models\User;

class ReservationRepository
{
    public function hasActiveReservation(
        User $user,
        string $dropUuid
    ): bool {
        return Reservation::query()
            ->where('user_uuid', $user->uuid)
            ->where('drop_uuid', $dropUuid)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->exists();
    }

    public function create(array $data): Reservation
    {
        return Reservation::query()->create($data);
    }

}
