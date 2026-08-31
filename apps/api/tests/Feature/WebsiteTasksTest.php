<?php

namespace Tests\Feature;

use App\Enums\OpportunityType;
use App\Enums\OrganizationRole;
use App\Models\CrawlRun;
use App\Models\Opportunity;
use App\Models\Task;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebsiteTasksTest extends TestCase
{
    use RefreshDatabase;

    private function memberFor(Website $website, OrganizationRole $role = OrganizationRole::Viewer): User
    {
        $member = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($member, ['role' => $role]);

        return $member;
    }

    public function test_a_manager_can_convert_an_opportunity_into_a_task(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        $opportunity = Opportunity::factory()->for($website)->for($run, 'crawlRun')->create([
            'type' => OpportunityType::SchemaOpportunity,
            'title' => 'Add Product schema to /pricing',
        ]);

        $response = $this->actingAs($manager)->postJson(
            "/api/v1/websites/{$website->id}/opportunities/{$opportunity->id}/convert-to-task",
        );

        $response->assertCreated()
            ->assertJsonPath('data.type', 'create_schema')
            ->assertJsonPath('data.title', 'Add Product schema to /pricing')
            ->assertJsonPath('data.status', 'recommended')
            ->assertJsonPath('data.opportunity_id', $opportunity->id);
        $this->assertDatabaseHas('tasks', ['website_id' => $website->id, 'opportunity_id' => $opportunity->id]);
    }

    public function test_a_viewer_cannot_convert_an_opportunity_into_a_task(): void
    {
        $website = Website::factory()->verified()->create();
        $viewer = $this->memberFor($website, OrganizationRole::Viewer);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        $opportunity = Opportunity::factory()->for($website)->for($run, 'crawlRun')->create();

        $response = $this->actingAs($viewer)->postJson(
            "/api/v1/websites/{$website->id}/opportunities/{$opportunity->id}/convert-to-task",
        );

        $response->assertForbidden();
        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_lists_tasks_filtered_by_status(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        Task::factory()->for($website)->create(['organization_id' => $website->organization_id, 'status' => 'recommended']);
        Task::factory()->for($website)->create(['organization_id' => $website->organization_id, 'status' => 'completed']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/tasks?status=completed");

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'completed');
    }

    public function test_a_manager_can_move_a_task_through_its_real_lifecycle(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $task = Task::factory()->for($website)->create(['organization_id' => $website->organization_id, 'status' => 'recommended']);

        $response = $this->actingAs($manager)->patchJson("/api/v1/websites/{$website->id}/tasks/{$task->id}/status", ['status' => 'queued']);

        $response->assertOk()->assertJsonPath('data.status', 'queued');
    }

    public function test_completing_a_task_stamps_completed_at(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $task = Task::factory()->for($website)->create(['organization_id' => $website->organization_id, 'status' => 'in_progress']);

        $response = $this->actingAs($manager)->patchJson("/api/v1/websites/{$website->id}/tasks/{$task->id}/status", ['status' => 'completed']);

        $response->assertOk();
        $this->assertNotNull($task->fresh()->completed_at);
    }

    public function test_a_task_cannot_skip_straight_from_recommended_to_completed(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $task = Task::factory()->for($website)->create(['organization_id' => $website->organization_id, 'status' => 'recommended']);

        $response = $this->actingAs($manager)->patchJson("/api/v1/websites/{$website->id}/tasks/{$task->id}/status", ['status' => 'completed']);

        $response->assertStatus(422);
        $this->assertSame('recommended', $task->fresh()->status->value);
    }

    public function test_a_task_belonging_to_a_different_website_is_not_reachable(): void
    {
        $websiteA = Website::factory()->verified()->create();
        $websiteB = Website::factory()->verified()->create();
        $manager = $this->memberFor($websiteA, OrganizationRole::Manager);
        $taskOnB = Task::factory()->for($websiteB)->create(['organization_id' => $websiteB->organization_id]);

        $response = $this->actingAs($manager)->patchJson("/api/v1/websites/{$websiteA->id}/tasks/{$taskOnB->id}/status", ['status' => 'queued']);

        $response->assertNotFound();
    }
}
