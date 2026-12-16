<?php

namespace Tests\Feature\Workspace;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class EnsureWorkspaceMemberTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'auth:sanctum', 'workspace.member'])
            ->get('/api/v1/workspaces/{workspace}/__current', fn (Workspace $workspace, CurrentWorkspace $current) => [
                'slug' => $current->get()->slug,
                'role' => $current->role()->value,
            ]);
    }

    public function test_it_resolves_the_current_workspace_and_role(): void
    {
        $workspace = Workspace::factory()->create();
        $agent = User::factory()->create();
        $workspace->members()->attach($agent->id, ['role' => 'agent']);

        Sanctum::actingAs($agent);

        $this->getJson("/api/v1/workspaces/{$workspace->slug}/__current")
            ->assertOk()
            ->assertExactJson(['slug' => $workspace->slug, 'role' => 'agent']);
    }

    public function test_non_members_cannot_tell_the_workspace_exists(): void
    {
        $workspace = Workspace::factory()->create();

        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/workspaces/{$workspace->slug}/__current")->assertNotFound();
        $this->getJson("/api/v1/workspaces/{$workspace->slug}/members")->assertNotFound();
        $this->getJson('/api/v1/workspaces/does-not-exist/members')->assertNotFound();
    }

    public function test_membership_is_queried_only_once_per_workspace_instance(): void
    {
        $workspace = Workspace::factory()->create();
        $owner = $workspace->owner;
        $workspace = Workspace::find($workspace->id);

        DB::enableQueryLog();
        $workspace->roleOf($owner);
        $workspace->roleOf($owner);
        $workspace->hasMember($owner);

        $this->assertCount(1, DB::getQueryLog());
        $this->assertSame(WorkspaceRole::Owner, $workspace->roleOf($owner));
    }

    public function test_reading_before_resolution_fails_loudly(): void
    {
        $this->expectException(LogicException::class);

        app(CurrentWorkspace::class)->get();
    }
}
