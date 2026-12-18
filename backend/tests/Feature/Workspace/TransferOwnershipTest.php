<?php

namespace Tests\Feature\Workspace;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TransferOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $owner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['password' => 'secret-password']);
        $this->workspace = Workspace::factory()->for($this->owner, 'owner')->create();
        $this->admin = User::factory()->create(['password' => 'secret-password']);
        $this->workspace->members()->attach($this->admin->id, ['role' => 'admin']);
    }

    private function transfer(array $payload)
    {
        return $this->postJson("/api/v1/workspaces/{$this->workspace->slug}/transfer-ownership", $payload);
    }

    public function test_owner_can_hand_the_workspace_to_a_member(): void
    {
        Sanctum::actingAs($this->owner);

        $this->transfer(['user_id' => $this->admin->id, 'password' => 'secret-password'])
            ->assertOk()
            ->assertJsonPath('role', 'admin')
            ->assertJsonPath('owner.id', $this->admin->id);

        $workspace = $this->workspace->fresh();
        $this->assertSame($this->admin->id, $workspace->owner_id);
        $this->assertSame(WorkspaceRole::Owner, $workspace->roleOf($this->admin));
        $this->assertSame(WorkspaceRole::Admin, $workspace->roleOf($this->owner));
    }

    public function test_the_new_owner_can_then_delete_the_workspace_and_the_old_one_cannot(): void
    {
        Sanctum::actingAs($this->owner);
        $this->transfer(['user_id' => $this->admin->id, 'password' => 'secret-password'])->assertOk();

        $this->deleteJson("/api/v1/workspaces/{$this->workspace->slug}")->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/v1/workspaces/{$this->workspace->slug}")->assertNoContent();
    }

    public function test_the_current_password_is_required(): void
    {
        Sanctum::actingAs($this->owner);

        $this->transfer(['user_id' => $this->admin->id, 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'The password is incorrect.');

        $this->assertSame($this->owner->id, $this->workspace->fresh()->owner_id);
    }

    public function test_the_new_owner_must_be_a_member(): void
    {
        $outsider = User::factory()->create();
        Sanctum::actingAs($this->owner);

        $this->transfer(['user_id' => $outsider->id, 'password' => 'secret-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');

        $this->assertSame($this->owner->id, $this->workspace->fresh()->owner_id);
    }

    public function test_the_owner_cannot_transfer_to_themselves(): void
    {
        Sanctum::actingAs($this->owner);

        $this->transfer(['user_id' => $this->owner->id, 'password' => 'secret-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');
    }

    public function test_admins_cannot_transfer_ownership(): void
    {
        Sanctum::actingAs($this->admin);

        $this->transfer(['user_id' => $this->admin->id, 'password' => 'secret-password'])
            ->assertForbidden();

        $this->assertSame($this->owner->id, $this->workspace->fresh()->owner_id);
    }

    public function test_non_members_get_a_not_found(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->transfer(['user_id' => $this->admin->id, 'password' => 'secret-password'])
            ->assertNotFound();
    }
}
