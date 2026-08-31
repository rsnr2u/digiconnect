<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_update_their_name_without_affecting_verification(): void
    {
        $user = User::factory()->create(['name' => 'Old Name']);

        $response = $this->actingAs($user)->putJson('/api/v1/auth/profile', [
            'name' => 'New Name',
            'email' => $user->email,
        ]);

        $response->assertOk()->assertJsonPath('data.name', 'New Name');
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_changing_email_resets_verification_and_sends_a_new_link(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);

        $response = $this->actingAs($user)->putJson('/api/v1/auth/profile', [
            'name' => $user->name,
            'email' => 'new@example.com',
        ]);

        $response->assertOk()->assertJsonPath('data.email_verified', false);
        $fresh = $user->fresh();
        $this->assertSame('new@example.com', $fresh->email);
        $this->assertNull($fresh->email_verified_at);
        Notification::assertSentTo($fresh, VerifyEmail::class);
    }

    public function test_email_must_stay_unique_when_updating_profile(): void
    {
        $other = User::factory()->create(['email' => 'taken@example.com']);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->putJson('/api/v1/auth/profile', [
            'name' => $user->name,
            'email' => $other->email,
        ]);

        $this->assertApiValidationError($response, 'email');
    }

    public function test_a_user_can_change_their_password_with_the_correct_current_password(): void
    {
        $user = User::factory()->create(['password' => bcrypt('old-password')]);

        $response = $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'current_password' => 'old-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        $response->assertOk();
        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_changing_password_fails_with_the_wrong_current_password(): void
    {
        $user = User::factory()->create(['password' => bcrypt('old-password')]);

        $response = $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'current_password' => 'wrong-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        $this->assertApiValidationError($response, 'current_password');
        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }
}
