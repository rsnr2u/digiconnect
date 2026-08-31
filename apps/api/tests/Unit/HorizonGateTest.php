<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class HorizonGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_denies_everyone_when_no_admin_emails_are_configured(): void
    {
        config(['horizon.admin_emails' => '']);
        $user = User::factory()->create();

        $this->assertFalse(Gate::forUser($user)->allows('viewHorizon'));
    }

    public function test_allows_an_email_on_the_configured_allowlist(): void
    {
        $user = User::factory()->create(['email' => 'ops@digiconnect.example']);
        config(['horizon.admin_emails' => 'someone-else@example.com, ops@digiconnect.example']);

        $this->assertTrue(Gate::forUser($user)->allows('viewHorizon'));
    }

    public function test_denies_an_email_not_on_the_allowlist(): void
    {
        $user = User::factory()->create(['email' => 'random@example.com']);
        config(['horizon.admin_emails' => 'ops@digiconnect.example']);

        $this->assertFalse(Gate::forUser($user)->allows('viewHorizon'));
    }
}
