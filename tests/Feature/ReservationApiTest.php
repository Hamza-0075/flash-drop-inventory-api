<?php

namespace Tests\Feature;

use App\Models\Drop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class ReservationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Redis::connection('cache')->flushdb();
    }

    public function test_authenticated_user_can_reserve_a_drop(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user, [
            'drops:read',
            'drops:reserve',
        ]);

        $drop = Drop::factory()->create([
            'total_stock' => 10,
            'available_stock' => 10,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $this->getJson('/api/v1/drops')
            ->assertOk();

        $response = $this->withHeader(
            'Idempotency-Key',
            'api-reservation-test-001'
        )->postJson("/api/v1/drops/{$drop->uuid}/reserve", [
            'quantity' => 2,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath(
                'message',
                'Reservation created successfully.'
            )
            ->assertJsonPath('data.drop_uuid', $drop->uuid)
            ->assertJsonPath('data.quantity', 2)
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 8,
        ]);

        $this->assertDatabaseHas('reservations', [
            'user_uuid' => $user->uuid,
            'drop_uuid' => $drop->uuid,
            'quantity' => 2,
            'status' => 'pending',
        ]);
    }

    public function test_guest_cannot_reserve_a_drop(): void
    {
        $drop = Drop::factory()->create([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $response = $this->withHeader(
            'Idempotency-Key',
            'guest-reservation-test-001'
        )->postJson("/api/v1/drops/{$drop->uuid}/reserve", [
            'quantity' => 1,
        ]);

        $response->assertUnauthorized();

        $this->assertDatabaseCount('reservations', 0);
    }
    public function test_user_without_reservation_ability_cannot_reserve_a_drop(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user, ['drops:read']);

        $drop = Drop::factory()->create([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $this->getJson('/api/v1/drops')->assertOk();

        $response = $this->withHeader(
            'Idempotency-Key',
            'no-reserve-ability-test-001'
        )->postJson("/api/v1/drops/{$drop->uuid}/reserve", [
            'quantity' => 1,
        ]);

        $response->assertForbidden();

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_reservation_requires_idempotency_key(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user, [
            'drops:read',
            'drops:reserve',
        ]);

        $drop = Drop::factory()->create([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $this->getJson('/api/v1/drops')->assertOk();

        $response = $this->postJson(
            "/api/v1/drops/{$drop->uuid}/reserve",
            ['quantity' => 1]
        );

        $response
            ->assertBadRequest()
            ->assertJson([
                'message' => 'A valid Idempotency-Key header is required.',
            ]);

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_reservation_rejects_zero_quantity(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user, [
            'drops:read',
            'drops:reserve',
        ]);

        $drop = Drop::factory()->create([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $this->getJson('/api/v1/drops')->assertOk();

        $response = $this->withHeader(
            'Idempotency-Key',
            'zero-quantity-api-test-001'
        )->postJson("/api/v1/drops/{$drop->uuid}/reserve", [
            'quantity' => 0,
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_reservation_rejects_quantity_above_two(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user, [
            'drops:read',
            'drops:reserve',
        ]);

        $drop = Drop::factory()->create([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $this->getJson('/api/v1/drops')->assertOk();

        $response = $this->withHeader(
            'Idempotency-Key',
            'maximum-quantity-api-test-001'
        )->postJson("/api/v1/drops/{$drop->uuid}/reserve", [
            'quantity' => 3,
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_user_cannot_reserve_an_upcoming_drop(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user, [
            'drops:read',
            'drops:reserve',
        ]);

        $drop = Drop::factory()->create([
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
        ]);

        $this->getJson('/api/v1/drops')->assertOk();

        $response = $this->withHeader(
            'Idempotency-Key',
            'upcoming-drop-api-test-001'
        )->postJson("/api/v1/drops/{$drop->uuid}/reserve", [
            'quantity' => 1,
        ]);

        $response
            ->assertConflict()
            ->assertJson([
                'message' => 'This drop is not currently open for reservations.',
            ]);

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_user_cannot_reserve_an_expired_drop(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user, [
            'drops:read',
            'drops:reserve',
        ]);

        $drop = Drop::factory()->create([
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
        ]);

        app(\App\Services\DropCatalogueCache::class)
            ->clearCatalogueCache();

        $this->getJson('/api/v1/drops')->assertOk();

        $response = $this->withHeader(
            'Idempotency-Key',
            'expired-drop-api-test-001'
        )->postJson("/api/v1/drops/{$drop->uuid}/reserve", [
            'quantity' => 1,
        ]);

        $response
            ->assertConflict()
            ->assertJson([
                'message' => 'This drop is not currently open for reservations.',
            ]);

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_reservation_rejects_invalid_drop_uuid(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user, [
            'drops:read',
            'drops:reserve',
        ]);

        $response = $this->withHeader(
            'Idempotency-Key',
            'invalid-drop-api-test-001'
        )->postJson('/api/v1/drops/invalid-uuid/reserve', [
            'quantity' => 1,
        ]);

        $response
            ->assertBadRequest()
            ->assertJson([
                'message' => 'Invalid drop UUID.',
            ]);

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_reservation_fails_when_drop_metadata_is_missing_from_redis(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user, [
            'drops:read',
            'drops:reserve',
        ]);

        $drop = Drop::factory()->create([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        // Remove the drop metadata from Redis.
        app(\App\Services\DropCatalogueCache::class)
            ->clearDropMetadata($drop);

        $response = $this->withHeader(
            'Idempotency-Key',
            'missing-metadata-api-test-001'
        )->postJson("/api/v1/drops/{$drop->uuid}/reserve", [
            'quantity' => 1,
        ]);

        $response
            ->assertStatus(503)
            ->assertJson([
                'message' => 'Drop metadata is unavailable.',
            ]);

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_reservation_fails_when_redis_is_unavailable(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user, [
            'drops:read',
            'drops:reserve',
        ]);

        $drop = Drop::factory()->create([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        Redis::shouldReceive('connection')
            ->with('cache')
            ->andThrow(new \RuntimeException('Redis unavailable'));

        $response = $this->withHeader(
            'Idempotency-Key',
            'redis-failure-api-test-001'
        )->postJson("/api/v1/drops/{$drop->uuid}/reserve", [
            'quantity' => 1,
        ]);

        $response
            ->assertStatus(503)
            ->assertJson([
                'message' => 'Unable to verify drop availability.',
            ]);

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_repeated_request_with_same_idempotency_key_returns_same_reservation(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user, [
            'drops:read',
            'drops:reserve',
        ]);

        $drop = Drop::factory()->create([
            'total_stock' => 10,
            'available_stock' => 10,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $this->getJson('/api/v1/drops')->assertOk();

        $headers = [
            'Idempotency-Key' => 'same-request-api-test-001',
        ];

        $firstResponse = $this->withHeaders($headers)
            ->postJson("/api/v1/drops/{$drop->uuid}/reserve", [
                'quantity' => 2,
            ]);

        $firstResponse->assertCreated();

        $firstReservationUuid = $firstResponse->json('data.uuid');

        $secondResponse = $this->withHeaders($headers)
            ->postJson("/api/v1/drops/{$drop->uuid}/reserve", [
                'quantity' => 2,
            ]);

        $secondResponse
            ->assertCreated()
            ->assertJsonPath('data.uuid', $firstReservationUuid);

        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 8,
        ]);

        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_same_idempotency_key_with_different_data_returns_conflict(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user, [
            'drops:read',
            'drops:reserve',
        ]);

        $drop = Drop::factory()->create([
            'total_stock' => 10,
            'available_stock' => 10,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $this->getJson('/api/v1/drops')->assertOk();

        $headers = [
            'Idempotency-Key' => 'conflict-api-test-001',
        ];

        $this->withHeaders($headers)
            ->postJson("/api/v1/drops/{$drop->uuid}/reserve", [
                'quantity' => 2,
            ])
            ->assertCreated();

        $response = $this->withHeaders($headers)
            ->postJson("/api/v1/drops/{$drop->uuid}/reserve", [
                'quantity' => 1,
            ]);

        $response->assertConflict();

        $this->assertDatabaseHas('drops', [
            'uuid' => $drop->uuid,
            'available_stock' => 8,
        ]);

        $this->assertDatabaseCount('reservations', 1);
    }
}
