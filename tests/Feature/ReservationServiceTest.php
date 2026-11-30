<?php

namespace Tests\Feature;

use App\Models\Drop;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Services\DropStockProjection;
use Carbon\Carbon;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ReservationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_reserve_a_drop(): void
    {
        $user = User::factory()->create();

        $drop = Drop::factory()->create([
            'total_stock' => 10,
            'available_stock' => 10,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $result = app(ReservationService::class)->reserve(
            $user,
            $drop,
            2,
            'test-reservation-001'
        );

        $this->assertSame(201, $result['status']);

        $this->assertSame(
            'Reservation created successfully.',
            $result['body']['message']
        );

        $reservationUuid = $result['body']['data']['uuid'];

        $this->assertSame($drop->uuid, $result['body']['data']['drop_uuid']);
        $this->assertSame(2, $result['body']['data']['quantity']);
        $this->assertSame('pending', $result['body']['data']['status']);

        $this->assertTrue(
            now()->lt(Carbon::parse(
                $result['body']['data']['expires_at']
            ))
        );
        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 8,
        ]);

        $this->assertDatabaseHas('reservations', [
            'uuid' => $reservationUuid,
            'status' => 'pending',
        ]);
    }

    public function test_user_cannot_create_duplicate_active_reservations(): void
    {
        $user = User::factory()->create();

        $drop = Drop::factory()->create([
            'total_stock' => 10,
            'available_stock' => 10,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $service = app(ReservationService::class);

        $service->reserve($user, $drop, 2, 'duplicate-test-001');

        try {
            $service->reserve($user, $drop, 1, 'duplicate-test-002');

            $this->fail('Expected duplicate reservation validation exception.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('drop', $exception->errors());
        }

        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 8,
        ]);

        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_user_cannot_reserve_more_than_available_stock(): void
    {
        $user = User::factory()->create();

        $drop = Drop::factory()->create([
            'total_stock' => 2,
            'available_stock' => 2,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        try {
            app(ReservationService::class)->reserve(
                $user,
                $drop,
                3,
                'insufficient-stock-001'
            );

            $this->fail('Expected insufficient stock validation exception.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 2,
        ]);

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_user_cannot_reserve_zero_items(): void
    {
        $user = User::factory()->create();
        $drop = Drop::factory()->create();

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(ReservationService::class)->reserve(
            $user,
            $drop,
            0,
            'zero-quantity-001'
        );
    }

    public function test_user_cannot_reserve_more_than_two_items(): void
    {
        $user = User::factory()->create();
        $drop = Drop::factory()->create();

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(ReservationService::class)->reserve(
            $user,
            $drop,
            3,
            'maximum-quantity-001'
        );
    }

    public function test_reservation_succeeds_when_redis_sync_fails(): void
    {
        $user = User::factory()->create();

        $drop = Drop::factory()->create([
            'total_stock' => 10,
            'available_stock' => 10,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $projection = $this->mock(DropStockProjection::class);

        $projection->shouldReceive('withStockLock')
            ->once()
            ->andReturnUsing(
                fn(Drop $drop, callable $callback) => $callback()
            );

        $projection->shouldReceive('syncFromDatabase')
            ->once()
            ->andThrow(new \RuntimeException('Redis unavailable'));

        $projection->shouldReceive('invalidate')
            ->once()
            ->andReturnNull();

        $result = app(ReservationService::class)->reserve(
            $user,
            $drop,
            2,
            'redis-sync-failure-001'
        );

        $this->assertSame(201, $result['status']);

        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 8,
        ]);

        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_same_idempotency_key_returns_existing_reservation(): void
    {
        $user = User::factory()->create();

        $drop = Drop::factory()->create([
            'total_stock' => 10,
            'available_stock' => 10,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $service = app(ReservationService::class);

        $firstResponse = $service->reserve(
            $user,
            $drop,
            2,
            'same-request-001'
        );

        $secondResponse = $service->reserve(
            $user,
            $drop,
            2,
            'same-request-001'
        );

        $this->assertSame(201, $firstResponse['status']);
        $this->assertSame(201, $secondResponse['status']);

        $this->assertJsonStringEqualsJsonString(
            json_encode($firstResponse['body']),
            json_encode($secondResponse['body'])
        );

        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 8,
        ]);

        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseCount('idempotency_keys', 1);
    }

    public function test_same_idempotency_key_with_different_data_returns_conflict(): void
    {
        $user = User::factory()->create();

        $drop = Drop::factory()->create([
            'total_stock' => 10,
            'available_stock' => 10,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $service = app(ReservationService::class);

        $service->reserve(
            $user,
            $drop,
            2,
            'conflict-test-001'
        );

        try {
            $service->reserve(
                $user,
                $drop,
                1,
                'conflict-test-001'
            );

            $this->fail('Expected an idempotency conflict.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 8,
        ]);

        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseCount('idempotency_keys', 1);
    }

    public function test_expired_idempotency_key_can_be_reused(): void
    {
        $user = User::factory()->create();

        $drop = Drop::factory()->create([
            'total_stock' => 10,
            'available_stock' => 10,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $service = app(ReservationService::class);

        $firstResponse = $service->reserve(
            $user,
            $drop,
            2,
            'expired-key-test-001'
        );

        \App\Models\IdempotencyKey::query()
            ->where('user_uuid', $user->uuid)
            ->where('key', 'expired-key-test-001')
            ->update([
                'expires_at' => now()->subMinute(),
            ]);

        // Expire the first reservation so the user can reserve again.
        \App\Models\Reservation::query()
            ->where('uuid', $firstResponse['body']['data']['uuid'])
            ->update([
                'expires_at' => now()->subMinute(),
            ]);

        $secondResponse = $service->reserve(
            $user,
            $drop,
            1,
            'expired-key-test-001'
        );

        $this->assertSame(201, $secondResponse['status']);

        $this->assertNotSame(
            $firstResponse['body']['data']['uuid'],
            $secondResponse['body']['data']['uuid']
        );

        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 7,
        ]);

        $this->assertDatabaseCount('reservations', 2);
        $this->assertDatabaseCount('idempotency_keys', 1);
    }
}
