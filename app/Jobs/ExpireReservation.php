<?php

namespace App\Jobs;

use App\Models\Drop;
use App\Models\Reservation;
use App\Services\DropStockProjection;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ExpireReservation implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $reservationUuid
    ) {}

    public function handle(DropStockProjection $stockProjection): void
    {
        $reservation = Reservation::query()
            ->find($this->reservationUuid);

        if (! $reservation) {
            return;
        }

        $drop = Drop::query()->find($reservation->drop_uuid);

        if (! $drop) {
            return;
        }

        $stockProjection->withStockLock($drop, function () use (
            $drop,
            $stockProjection
        ) {
            DB::transaction(function () use ($drop) {
                $reservation = Reservation::query()
                    ->where('uuid', $this->reservationUuid)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $reservation ||
                    $reservation->status !== 'pending' ||
                    $reservation->expires_at->isFuture()
                ) {
                    return;
                }

                $lockedDrop = Drop::query()
                    ->where('uuid', $drop->uuid)
                    ->lockForUpdate()
                    ->first();

                if (! $lockedDrop) {
                    return;
                }

                $reservation->update([
                    'status' => 'expired',
                ]);

                $lockedDrop->increment(
                    'available_stock',
                    $reservation->quantity
                );
            });

            try {
                $stockProjection->syncFromDatabase($drop);
            } catch (\Throwable $exception) {
                report($exception);

                try {
                    $stockProjection->invalidate($drop);
                } catch (\Throwable $invalidationException) {
                    report($invalidationException);

                    throw $invalidationException;
                }
            }
        });
    }
}
