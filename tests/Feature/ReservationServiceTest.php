<?php

namespace Tests\Feature;

use App\Models\Drop;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use App\Services\DropStockProjection;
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

        $reservation = app(ReservationService::class)->reserve(
            $user,
            $drop,
            2
        );

        $this->assertInstanceOf(Reservation::class, $reservation);
        $this->assertSame($user->uuid, $reservation->user_uuid);
        $this->assertSame($drop->uuid, $reservation->drop_uuid);
        $this->assertSame(2, $reservation->quantity);
        $this->assertSame('pending', $reservation->status);
        $this->assertTrue($reservation->expires_at->isFuture());

        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 8,
        ]);

        $this->assertDatabaseHas('reservations', [
            'uuid' => $reservation->uuid,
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

        $service->reserve($user, $drop, 2);

        try {
            $service->reserve($user, $drop, 1);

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
            app(ReservationService::class)->reserve($user, $drop, 3);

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

        app(ReservationService::class)->reserve($user, $drop, 0);
    }

    public function test_user_cannot_reserve_more_than_two_items(): void
    {
        $user = User::factory()->create();
        $drop = Drop::factory()->create();

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(ReservationService::class)->reserve($user, $drop, 3);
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

        $reservation = app(ReservationService::class)->reserve(
            $user,
            $drop,
            2
        );

        $this->assertInstanceOf(Reservation::class, $reservation);

        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 8,
        ]);

        $this->assertDatabaseCount('reservations', 1);
    }
}
