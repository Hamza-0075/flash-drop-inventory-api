<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreReservationRequest;
use App\Models\Drop;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;

class ReservationController extends Controller
{
    public function __construct(
        protected ReservationService $reservationService
    ) {}

    public function store(
        StoreReservationRequest $request,
        string $drop
    ): JsonResponse {
        $drop = Drop::query()->findOrFail($drop);

        $idempotencyKey = $request->attributes->get('idempotency_key');

        if (! is_string($idempotencyKey)) {
            abort(400, 'A valid Idempotency-Key header is required.');
        }

        $result = $this->reservationService->reserve(
            $request->user(),
            $drop,
            $request->validated('quantity'),
            $idempotencyKey
        );

        return response()->json(
            $result['body'],
            $result['status']
        );
    }

    public function confirm(string $reservation): JsonResponse
    {
        $confirmedReservation = $this->reservationService->confirm(
            request()->user(),
            $reservation
        );

        return response()->json([
            'message' => 'Reservation confirmed successfully.',
            'data' => [
                'uuid' => $confirmedReservation->uuid,
                'drop_uuid' => $confirmedReservation->drop_uuid,
                'quantity' => $confirmedReservation->quantity,
                'status' => $confirmedReservation->status,
                'expires_at' => $confirmedReservation->expires_at->toISOString(),
            ],
        ]);
    }
}
