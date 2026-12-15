<?php

namespace Tests\Feature\Workspace;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkspaceMemberTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create();
        $this->agent = User::factory()->create(['name' => 'Bilal']);
        $this->workspace->members()->attach($this->agent->id, ['role' => 'agent']);
    }

    public function test_members_can_list_the_team(): void
    {
        Sanctum::actingAs($this->agent);

        $this->getJson("/api/v1/workspaces/{$this->workspace->slug}/members")
            ->assertOk()
            ->assertJsonCount(2);
    }

    public function test_owner_can_promote_an_agent_to_admin(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->patchJson("/api/v1/workspaces/{$this->workspace->slug}/members/{$this->agent->id}", ['role' => 'admin'])
            ->assertOk()
            ->assertJsonPath('role', 'admin');
    }

    public function test_the_owner_role_cannot_be_assigned_or_changed(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->patchJson("/api/v1/workspaces/{$this->workspace->slug}/members/{$this->agent->id}", ['role' => 'owner'])
            ->assertUnprocessable();

        $this->patchJson("/api/v1/workspaces/{$this->workspace->slug}/members/{$this->workspace->owner_id}", ['role' => 'agent'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('member');
    }

    public function test_agents_cannot_remove_members(): void
    {
        Sanctum::actingAs($this->agent);

        $this->deleteJson("/api/v1/workspaces/{$this->workspace->slug}/members/{$this->workspace->owner_id}")
            ->assertForbidden();
    }

    public function test_owner_can_remove_a_member(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->deleteJson("/api/v1/workspaces/{$this->workspace->slug}/members/{$this->agent->id}")
            ->assertNoContent();

        $this->assertFalse($this->workspace->hasMember($this->agent));
    }
}
