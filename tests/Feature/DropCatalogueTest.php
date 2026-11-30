<?php

namespace Tests\Feature;

use App\Models\Drop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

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
}
