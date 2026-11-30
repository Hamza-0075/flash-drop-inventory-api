<?php

namespace Tests\Feature;

use App\Models\Drop;
use App\Models\User;
use Tests\TestCase;
use Illuminate\Support\Facades\Redis;
use App\Services\ReservationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Foundation\Testing\RefreshDatabase;

class DropCatalogueTest extends TestCase
{

    use RefreshDatabase;

    public function test_guest_cannot_access_drops_catalogue(): void
    {
        $response = $this->getJson('/api/v1/drops');

        $response->assertUnauthorized();
    }

    public function test_user_with_read_ability_can_access_drops_catalogue(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('test-token', ['drops:read']);

        $response = $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/drops');

        $response->assertOk();
    }

    public function test_user_without_read_ability_cannot_access_drops_catalogue(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('test-token', ['drops:reserve']);

        $response = $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/drops');

        $response->assertForbidden();
    }

    public function test_catalogue_returns_active_and_upcoming_drops_but_excludes_expired_drops(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('test-token', ['drops:read']);

        $activeDrop = Drop::factory()->create([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $upcomingDrop = Drop::factory()->create([
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
        ]);

        $expiredDrop = Drop::factory()->create([
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
        ]);

        $response = $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/drops');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment([
                'uuid' => $activeDrop->uuid,
            ])
            ->assertJsonFragment([
                'uuid' => $upcomingDrop->uuid,
            ])
            ->assertJsonMissing([
                'uuid' => $expiredDrop->uuid,
            ]);
    }

    public function test_catalogue_returns_live_redis_stock_instead_of_mysql_stock(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('test-token', ['drops:read']);

        $drop = Drop::factory()->create([
            'total_stock' => 10,
            'available_stock' => 7,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        Redis::connection('cache')->set(
            "drops:stock:{$drop->uuid}",
            4
        );

        $response = $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/drops');

        $response->assertOk()
            ->assertJsonFragment([
                'uuid' => $drop->uuid,
                'available_stock' => 4,
            ]);
    }

    public function test_catalogue_stock_updates_after_reservation(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken(
            'test-token',
            ['drops:read']
        );

        $drop = Drop::factory()->create([
            'total_stock' => 10,
            'available_stock' => 10,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $reservationService = app(ReservationService::class);

        $reservationService->reserve(
            $user,
            $drop,
            2,
            'catalogue-stock-test-001'
        );

        $response = $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/drops');

        $response->assertOk()
            ->assertJsonFragment([
                'uuid' => $drop->uuid,
                'available_stock' => 8,
            ]);
    }

    public function test_catalogue_excludes_drop_that_expires_after_metadata_is_cached(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('test-token', ['drops:read']);

        $drop = Drop::factory()->create([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addMinute(),
        ]);

        // Populate the metadata cache while the drop is active.
        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/drops')
            ->assertJsonFragment([
                'uuid' => $drop->uuid,
            ]);

        // Move time forward beyond the drop's expiration.
        $this->travel(2)->minutes();

        $response = $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/drops');

        $response->assertOk()
            ->assertJsonMissing([
                'uuid' => $drop->uuid,
            ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('drops:catalogue:metadata');

        Redis::connection('cache')->flushdb();
    }
}
