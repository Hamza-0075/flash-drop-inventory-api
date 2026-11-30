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
}
