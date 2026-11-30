<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProtectedRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_protected_route(): void
    {
        $response = $this->getJson('/api/v1/test-auth');

        $response->assertUnauthorized();
    }

    public function test_authenticated_user_with_read_ability_can_access_protected_route(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('test-token', ['drops:read']);

        $response = $this->withHeader(
            'Authorization',
            'Bearer ' . $token->plainTextToken
        )->getJson('/api/v1/test-auth');

        $response->assertOk()
            ->assertJson([
                'user' => $user->uuid,
            ]);
    }

    public function test_authenticated_user_without_read_ability_cannot_access_protected_route(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('test-token', ['drops:reserve']);

        $response = $this->withHeader(
            'Authorization',
            'Bearer ' . $token->plainTextToken
        )->getJson('/api/v1/test-auth');

        $response->assertForbidden();
    }
}
