<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class EnsureDropWindowIsOpen
{
    private const METADATA_KEY_PREFIX = 'drops:metadata:';

    public function handle(Request $request, Closure $next): Response
    {
        $idempotencyKey = $request->header('Idempotency-Key');

        if (
            ! is_string($idempotencyKey) ||
            trim($idempotencyKey) === '' ||
            strlen($idempotencyKey) > 255
        ) {
            return response()->json([
                'message' => 'A valid Idempotency-Key header is required.',
            ], 400);
        }

        $dropUuid = $request->route('drop');

        if (! is_string($dropUuid) || ! Str::isUuid($dropUuid)) {
            return response()->json([
                'message' => 'Invalid drop UUID.',
            ], 400);
        }

        try {
            $metadata = Redis::connection('cache')->get(
                self::METADATA_KEY_PREFIX . $dropUuid
            );

            if ($metadata === null) {
                return response()->json([
                    'message' => 'Drop metadata is unavailable.',
                ], 503);
            }

            $metadata = json_decode($metadata, true, flags: JSON_THROW_ON_ERROR);

            if (
                ! is_array($metadata) ||
                ! isset($metadata['starts_at'], $metadata['ends_at'])
            ) {
                return response()->json([
                    'message' => 'Drop metadata is invalid.',
                ], 503);
            }

            $now = now();

            $startsAt = Carbon::parse($metadata['starts_at']);
            $endsAt = Carbon::parse($metadata['ends_at']);

            if ($now->lt($startsAt) || $now->gte($endsAt)) {
                return response()->json([
                    'message' => 'This drop is not currently open for reservations.',
                ], 409);
            }
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Unable to verify drop availability.',
            ], 503);
        }

        $normalizedKey = $idempotencyKey |> trim(...);
        $request->attributes->set('idempotency_key', $normalizedKey);

        return $next($request);
    }
}
