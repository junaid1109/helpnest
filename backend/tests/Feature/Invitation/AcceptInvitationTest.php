<?php

namespace Tests\Feature\Invitation;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AcceptInvitationTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private string $token;

    private WorkspaceInvitation $invitation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['name' => 'Acme Support']);
        $this->token = Str::random(64);
        $this->invitation = WorkspaceInvitation::factory()->for($this->workspace)->create([
            'email' => 'sam@example.com',
            'role' => WorkspaceRole::Admin,
            'invited_by' => $this->workspace->owner_id,
            'token_hash' => WorkspaceInvitation::hashToken($this->token),
        ]);
    }

    public function test_anyone_with_the_link_can_preview_the_invitation(): void
    {
        $this->getJson("/api/v1/invitations/{$this->token}")
            ->assertOk()
            ->assertJsonPath('email', 'sam@example.com')
            ->assertJsonPath('role', 'admin')
            ->assertJsonPath('workspace.name', 'Acme Support')
            ->assertJsonPath('invited_by', $this->workspace->owner->name)
            ->assertJsonPath('has_account', false);
    }

    public function test_unknown_tokens_are_not_found(): void
    {
        $this->getJson('/api/v1/invitations/not-a-real-token')
            ->assertNotFound()
            ->assertJsonPath('code', 'not_found');
    }

    public function test_expired_invitations_are_gone(): void
    {
        $this->invitation->update(['expires_at' => now()->subDay()]);

        $this->getJson("/api/v1/invitations/{$this->token}")
            ->assertStatus(410)
            ->assertJsonPath('code', 'gone');
    }

    public function test_a_signed_in_user_with_the_invited_email_can_accept(): void
    {
        $user = User::factory()->create(['email' => 'Sam@Example.com']);
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/invitations/{$this->token}/accept")
            ->assertOk()
            ->assertJsonPath('slug', $this->workspace->slug)
            ->assertJsonPath('members_count', 2);

        $this->assertSame(WorkspaceRole::Admin, $this->workspace->fresh()->roleOf($user));
        $this->assertNotNull($this->invitation->fresh()->accepted_at);
    }

    public function test_an_invitation_cannot_be_used_twice(): void
    {
        Sanctum::actingAs(User::factory()->create(['email' => 'sam@example.com']));

        $this->postJson("/api/v1/invitations/{$this->token}/accept")->assertOk();
        $this->postJson("/api/v1/invitations/{$this->token}/accept")->assertStatus(410);
    }

    public function test_a_different_account_cannot_accept_someone_elses_invitation(): void
    {
        $intruder = User::factory()->create(['email' => 'intruder@example.com']);
        Sanctum::actingAs($intruder);

        $this->postJson("/api/v1/invitations/{$this->token}/accept")
            ->assertForbidden()
            ->assertJsonPath('message', 'This invitation was sent to a different email address.');

        $this->assertFalse($this->workspace->fresh()->hasMember($intruder));
        $this->assertNull($this->invitation->fresh()->accepted_at);
    }

    public function test_accepting_requires_authentication(): void
    {
        $this->postJson("/api/v1/invitations/{$this->token}/accept")->assertUnauthorized();
    }

    public function test_a_new_person_can_sign_up_from_the_invitation(): void
    {
        $response = $this->postJson("/api/v1/invitations/{$this->token}/register", [
            'name' => 'Sam Khan',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.email', 'sam@example.com')
            ->assertJsonPath('workspace.slug', $this->workspace->slug)
            ->assertJsonStructure(['token']);

        $user = User::firstWhere('email', 'sam@example.com');
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(WorkspaceRole::Admin, $this->workspace->fresh()->roleOf($user));

        $this->withToken($response->json('token'))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('workspaces.0.slug', $this->workspace->slug);
    }

    public function test_sign_up_is_refused_when_the_email_already_has_an_account(): void
    {
        User::factory()->create(['email' => 'sam@example.com']);

        $this->postJson("/api/v1/invitations/{$this->token}/register", [
            'name' => 'Sam Khan',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertNull($this->invitation->fresh()->accepted_at);
    }

    public function test_sign_up_validates_the_password(): void
    {
        $this->postJson("/api/v1/invitations/{$this->token}/register", [
            'name' => 'Sam Khan',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }
}
