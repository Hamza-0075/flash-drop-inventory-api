<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use App\Models\IdempotencyKey;

class IdempotencyService
{
    private const LOCK_TTL = 30;

    public function withLock(
        User $user,
        string $key,
        callable $callback
    ): mixed {
        $lockKey = "idempotency:{$user->uuid}:{$key}";

        $lock = Cache::store('redis')->lock(
            $lockKey,
            self::LOCK_TTL
        );

        return $lock->block(5, $callback);
    }

    public function findExisting(
        User $user,
        string $key
    ): ?IdempotencyKey {
        $existing = IdempotencyKey::query()
            ->where('user_uuid', $user->uuid)
            ->where('key', $key)
            ->first();

        if ($existing && $existing->expires_at->isPast()) {
            $existing->delete();

            return null;
        }

        return $existing;
    }

    public function generateRequestHash(
        string $dropUuid,
        int $quantity
    ): string {
        return hash('sha256', json_encode([
            'drop_uuid' => $dropUuid,
            'quantity' => $quantity,
        ], JSON_THROW_ON_ERROR));
    }

    public function checkRequestHash(
        IdempotencyKey $existing,
        string $requestHash
    ): void {
        if ($existing->request_hash !== $requestHash) {
            abort(409, 'This Idempotency-Key was already used with different request data.');
        }
    }

    public function saveResponse(
        User $user,
        string $key,
        string $requestHash,
        int $status,
        array $body
    ): IdempotencyKey {
        return IdempotencyKey::query()->create([
            'user_uuid' => $user->uuid,
            'key' => $key,
            'request_hash' => $requestHash,
            'response_status' => $status,
            'response_body' => $body,
            'expires_at' => now()->addHours(24),
        ]);
    }
}
