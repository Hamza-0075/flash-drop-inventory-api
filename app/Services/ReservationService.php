<?php

namespace App\Services;

use App\Models\Drop;
use App\Models\Reservation;
use App\Models\User;
use App\Repositories\ReservationRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReservationService
{
    public function __construct(
        protected ReservationRepository $reservationRepository,
        protected DropStockProjection $stockProjection
    ) {}

    public function reserve(
        User $user,
        Drop $drop,
        int $quantity
    ): Reservation {
        if ($quantity < 1 || $quantity > 2) {
            throw ValidationException::withMessages([
                'quantity' => ['You can reserve between 1 and 2 items.'],
            ]);
        }
        return $this->stockProjection->withStockLock(
            $drop,
            function () use ($user, $drop, $quantity) {

                $reservation = DB::transaction(function () use ($user, $drop, $quantity) {

                    User::query()
                        ->whereKey($user->uuid)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($this->reservationRepository->hasActiveReservation($user, $drop->uuid)) {
                        throw ValidationException::withMessages([
                            'drop' => ['You already have an active reservation for this drop.'],
                        ]);
                    }

                    $lockedDrop = Drop::query()
                        ->whereKey($drop->uuid)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($lockedDrop->available_stock < $quantity) {
                        throw ValidationException::withMessages([
                            'quantity' => ['Not enough stock available for this drop.'],
                        ]);
                    }

                    $lockedDrop->decrement('available_stock', $quantity);

                    return $this->reservationRepository->create([
                        'user_uuid' => $user->uuid,
                        'drop_uuid' => $lockedDrop->uuid,
                        'quantity' => $quantity,
                        'status' => 'pending',
                        'expires_at' => now()->addMinutes(5),
                    ]);
                });

                try {
                    $this->stockProjection->syncFromDatabase($drop);
                } catch (\Throwable $exception) {
                    report($exception);

                    try {
                        $this->stockProjection->invalidate($drop);
                    } catch (\Throwable $invalidationException) {
                        report($invalidationException);
                    }
                }

                return $reservation;
            }
        );
    }
}
