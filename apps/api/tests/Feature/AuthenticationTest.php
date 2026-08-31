<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_login_with_correct_credentials(): void
    {
        $user = User::factory()->create(['password' => bcrypt('password123')]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $response->assertOk()->assertJsonPath('data.id', $user->id);
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_fails_with_the_wrong_password(): void
    {
        $user = User::factory()->create(['password' => bcrypt('password123')]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertApiValidationError($response, 'email');
        $this->assertGuest();
    }

    public function test_login_is_throttled_after_five_failed_attempts(): void
    {
        $user = User::factory()->create(['password' => bcrypt('password123')]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ]);
        }

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $this->assertApiValidationError($response, 'email');
        $this->assertGuest();
    }

    public function test_a_user_can_logout(): void
    {
        // A real login (not actingAs()) so the session is established the
        // same way it would be for an actual browser client -- actingAs()
        // sets the guard's user directly and never touches the session,
        // so a logout() afterward has nothing real to undo.
        $user = User::factory()->create(['password' => bcrypt('password123')]);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertOk();

        $response = $this->postJson('/api/v1/auth/logout');

        $response->assertOk();

        // Explicitly the 'web' guard, not the default: Sanctum's guard
        // wrapper caches the user it resolved on first use, and that
        // cached copy outlives a 'web'-guard logout within a single test
        // process -- an artifact of the test harness reusing one PHP
        // process/container across these two simulated requests, not
        // something a real (independent) HTTP request would do. The
        // session invalidation this controller performs is what actually
        // matters, and 'web' reflects that directly.
        $this->assertGuest('web');
    }

    public function test_the_authenticated_user_endpoint_requires_authentication(): void
    {
        $response = $this->getJson('/api/v1/auth/user');

        $response->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_the_authenticated_user_endpoint_returns_the_user_and_their_organizations(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/v1/auth/user');

        $response->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.organizations', []);
    }
}
