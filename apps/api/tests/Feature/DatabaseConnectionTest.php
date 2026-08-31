<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Guards against a real bug found during Phase 1 verification: without
 * force="true" on phpunit.xml's DB_* entries, docker-compose's env_file
 * had already set DB_DATABASE to the DEV database as a real environment
 * variable, and PHPUnit's <env> silently declined to override it -- tests
 * were migrating and writing into the dev database instead of
 * digiconnect_testing. This test fails loudly if that regresses.
 */
class DatabaseConnectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_tests_run_against_the_dedicated_testing_database(): void
    {
        $this->assertSame('digiconnect_testing', DB::connection()->getDatabaseName());
    }

    public function test_a_factory_created_user_is_actually_persisted_and_retrievable(): void
    {
        $user = User::factory()->create(['email' => 'phase1-test@digiconnect.test']);

        $this->assertDatabaseHas('users', ['email' => 'phase1-test@digiconnect.test']);
        $this->assertSame($user->id, User::where('email', 'phase1-test@digiconnect.test')->firstOrFail()->id);
    }
}
