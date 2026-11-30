<?php

namespace App\Services;

use App\Models\Drop;
use App\Models\User;
use App\Repositories\ReservationRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Jobs\ExpireReservation;
use App\Models\Reservation;

class ReservationService
{
    public function __construct(
        protected ReservationRepository $reservationRepository,
        protected DropStockProjection $stockProjection,
        protected IdempotencyService $idempotencyService
    ) {}

    public function reserve(
        User $user,
        Drop $drop,
        int $quantity,
        string $idempotencyKey
    ): array {
        if ($quantity < 1 || $quantity > 2) {
            throw ValidationException::withMessages([
                'quantity' => ['You can reserve between 1 and 2 items.'],
            ]);
        }

        return $this->idempotencyService->withLock(
            $user,
            $idempotencyKey,
            function () use ($user, $drop, $quantity, $idempotencyKey) {

                $requestHash = $this->idempotencyService
                    ->generateRequestHash($drop->uuid, $quantity);

                $existing = $this->idempotencyService->findExisting(
                    $user,
                    $idempotencyKey
                );

                if ($existing) {
                    $this->idempotencyService->checkRequestHash(
                        $existing,
                        $requestHash
                    );

                    return [
                        'status' => $existing->response_status,
                        'body' => $existing->response_body,
                    ];
                }

                $result = $this->stockProjection->withStockLock(
                    $drop,
                    function () use (
                        $user,
                        $drop,
                        $quantity,
                        $idempotencyKey,
                        $requestHash
                    ) {
                        return DB::transaction(function () use (
                            $user,
                            $drop,
                            $quantity,
                            $idempotencyKey,
                            $requestHash
                        ) {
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

                            $reservation = $this->reservationRepository->create([
                                'user_uuid' => $user->uuid,
                                'drop_uuid' => $lockedDrop->uuid,
                                'quantity' => $quantity,
                                'status' => 'pending',
                                'expires_at' => now()->addMinutes(5),
                            ]);

                            ExpireReservation::dispatch($reservation->uuid)
                                ->delay($reservation->expires_at)
                                ->afterCommit();

                            $body = [
                                'message' => 'Reservation created successfully.',
                                'data' => [
                                    'uuid' => $reservation->uuid,
                                    'drop_uuid' => $reservation->drop_uuid,
                                    'quantity' => $reservation->quantity,
                                    'status' => $reservation->status,
                                    'expires_at' => $reservation->expires_at->toISOString(),
                                ],
                            ];

                            $this->idempotencyService->saveResponse(
                                $user,
                                $idempotencyKey,
                                $requestHash,
                                201,
                                $body
                            );

                            return [
                                'status' => 201,
                                'body' => $body,
                            ];
                        });
                    }
                );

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

                return $result;
            }
        );
    }

    public function confirm(User $user, string $reservationUuid): Reservation
    {
        $reservation = Reservation::query()
            ->where('uuid', $reservationUuid)
            ->where('user_uuid', $user->uuid)
            ->firstOrFail();

        $drop = Drop::query()->findOrFail($reservation->drop_uuid);

        return $this->stockProjection->withStockLock(
            $drop,
            function () use ($user, $reservationUuid) {
                return DB::transaction(function () use (
                    $user,
                    $reservationUuid
                ) {
                    $reservation = Reservation::query()
                        ->where('uuid', $reservationUuid)
                        ->where('user_uuid', $user->uuid)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($reservation->status !== 'pending') {
                        abort(409, 'This reservation cannot be confirmed.');
                    }

                    if ($reservation->expires_at->isPast()) {
                        abort(409, 'This reservation has expired.');
                    }

                    $reservation->update([
                        'status' => 'confirmed',
                    ]);

                    return $reservation->refresh();
                });
            }
        );
    }
}
