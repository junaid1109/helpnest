<?php

namespace Tests\Feature\Workspace;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_only_workspaces_the_user_belongs_to(): void
    {
        $user = User::factory()->create();
        $mine = Workspace::factory()->for($user, 'owner')->create(['name' => 'Mine']);
        Workspace::factory()->create(['name' => 'Someone else']);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/workspaces')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.slug', $mine->slug)
            ->assertJsonPath('0.role', 'owner')
            ->assertJsonPath('0.members_count', 1);
    }

    public function test_it_creates_a_workspace_with_a_unique_slug(): void
    {
        $user = User::factory()->create();
        Workspace::factory()->create(['slug' => 'globex']);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/workspaces', ['name' => 'Globex'])
            ->assertCreated()
            ->assertJsonPath('slug', 'globex-2');

        $this->assertSame(WorkspaceRole::Owner, Workspace::firstWhere('slug', 'globex-2')->roleOf($user));
    }

    public function test_non_members_get_a_not_found_response(): void
    {
        $workspace = Workspace::factory()->create();

        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/workspaces/{$workspace->slug}")->assertNotFound();
    }

    public function test_admins_can_update_but_agents_cannot(): void
    {
        $workspace = Workspace::factory()->create();
        $admin = User::factory()->create();
        $agent = User::factory()->create();
        $workspace->members()->attach([
            $admin->id => ['role' => 'admin'],
            $agent->id => ['role' => 'agent'],
        ]);

        Sanctum::actingAs($agent);
        $this->patchJson("/api/v1/workspaces/{$workspace->slug}", ['name' => 'Nope'])->assertForbidden();

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/workspaces/{$workspace->slug}", ['name' => 'Renamed', 'timezone' => 'Asia/Karachi'])
            ->assertOk()
            ->assertJsonPath('name', 'Renamed')
            ->assertJsonPath('timezone', 'Asia/Karachi');
    }

    public function test_only_the_owner_can_delete_a_workspace(): void
    {
        $workspace = Workspace::factory()->create();
        $admin = User::factory()->create();
        $workspace->members()->attach($admin->id, ['role' => 'admin']);

        Sanctum::actingAs($admin);
        $this->deleteJson("/api/v1/workspaces/{$workspace->slug}")->assertForbidden();

        Sanctum::actingAs($workspace->owner);
        $this->deleteJson("/api/v1/workspaces/{$workspace->slug}")->assertNoContent();

        $this->assertSoftDeleted($workspace);
    }
}
