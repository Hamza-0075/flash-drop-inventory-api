<?php

namespace Tests\Feature;

use App\Jobs\ExpireReservation;
use App\Models\Drop;
use App\Models\Reservation;
use App\Models\User;
use App\Services\DropStockProjection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class ExpireReservationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Redis::connection('cache')->flushdb();
    }

    public function test_expired_reservation_restores_stock(): void
    {
        $user = User::factory()->create();

        $drop = Drop::factory()->create([
            'total_stock' => 10,
            'available_stock' => 8,
        ]);

        $reservation = Reservation::query()->create([
            'user_uuid' => $user->uuid,
            'drop_uuid' => $drop->uuid,
            'quantity' => 2,
            'status' => 'pending',
            'expires_at' => now()->subMinute(),
        ]);

        $job = new ExpireReservation($reservation->uuid);

        $job->handle(app(DropStockProjection::class));

        $this->assertDatabaseHas('reservations', [
            'uuid' => $reservation->uuid,
            'status' => 'expired',
        ]);

        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 10,
        ]);
    }

    public function test_running_expiry_job_twice_does_not_restore_stock_twice(): void
    {
        $user = User::factory()->create();

        $drop = Drop::factory()->create([
            'total_stock' => 10,
            'available_stock' => 8,
        ]);

        $reservation = Reservation::query()->create([
            'user_uuid' => $user->uuid,
            'drop_uuid' => $drop->uuid,
            'quantity' => 2,
            'status' => 'pending',
            'expires_at' => now()->subMinute(),
        ]);

        $job = new ExpireReservation($reservation->uuid);

        $stockProjection = app(DropStockProjection::class);

        $job->handle($stockProjection);
        $job->handle($stockProjection);

        $this->assertDatabaseHas('reservations', [
            'uuid' => $reservation->uuid,
            'status' => 'expired',
        ]);

        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 10,
        ]);

        $this->assertEquals(
            10,
            $stockProjection->getAvailableStock($drop)
        );
    }
}
