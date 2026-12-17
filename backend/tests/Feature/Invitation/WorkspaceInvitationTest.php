<?php

namespace Tests\Feature\Invitation;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkspaceInvitationTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->workspace = Workspace::factory()->create(['name' => 'Acme Support']);
    }

    private function url(string $suffix = ''): string
    {
        return "/api/v1/workspaces/{$this->workspace->slug}/invitations{$suffix}";
    }

    public function test_an_admin_can_invite_someone_by_email(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $response = $this->postJson($this->url(), ['email' => 'New.Agent@Example.com', 'role' => 'agent']);

        $response->assertCreated()
            ->assertJsonPath('email', 'new.agent@example.com')
            ->assertJsonPath('role', 'agent')
            ->assertJsonMissingPath('token_hash');

        $invitation = WorkspaceInvitation::sole();
        $this->assertTrue($invitation->expires_at->between(now()->addDays(6), now()->addDays(8)));

        Notification::assertSentTo(
            new AnonymousNotifiable,
            WorkspaceInvitationNotification::class,
            function (WorkspaceInvitationNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($invitation) {
                return $notifiable->routes['mail'] === 'new.agent@example.com'
                    && WorkspaceInvitation::hashToken($notification->token) === $invitation->token_hash
                    && str_ends_with($notification->acceptUrl(), '/invitations/'.$notification->token);
            },
        );
    }

    public function test_the_invitation_email_names_the_workspace_and_role(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->postJson($this->url(), ['email' => 'sam@example.com', 'role' => 'admin'])->assertCreated();

        Notification::assertSentTo(new AnonymousNotifiable, WorkspaceInvitationNotification::class,
            function (WorkspaceInvitationNotification $notification) {
                $mail = $notification->toMail(new AnonymousNotifiable);

                return $mail->subject === 'Join Acme Support on HelpNest'
                    && str_contains(implode(' ', $mail->introLines), 'as Admin');
            });
    }

    public function test_inviting_the_same_email_again_issues_a_fresh_link(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->postJson($this->url(), ['email' => 'sam@example.com', 'role' => 'agent'])->assertCreated();
        $firstHash = WorkspaceInvitation::sole()->token_hash;

        $this->postJson($this->url(), ['email' => 'sam@example.com', 'role' => 'admin'])->assertOk();

        $invitation = WorkspaceInvitation::sole();
        $this->assertNotSame($firstHash, $invitation->token_hash);
        $this->assertSame(WorkspaceRole::Admin, $invitation->role);
        Notification::assertSentTimes(WorkspaceInvitationNotification::class, 2);
    }

    public function test_existing_members_cannot_be_invited(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->postJson($this->url(), ['email' => $this->workspace->owner->email, 'role' => 'agent'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        Notification::assertNothingSent();
    }

    public function test_the_owner_role_cannot_be_given_by_invitation(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->postJson($this->url(), ['email' => 'sam@example.com', 'role' => 'owner'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');
    }

    public function test_agents_cannot_invite_or_see_invitations(): void
    {
        $agent = User::factory()->create();
        $this->workspace->members()->attach($agent->id, ['role' => 'agent']);
        Sanctum::actingAs($agent);

        $this->postJson($this->url(), ['email' => 'sam@example.com', 'role' => 'agent'])->assertForbidden();
        $this->getJson($this->url())->assertForbidden();
    }

    public function test_it_lists_only_pending_invitations(): void
    {
        $pending = WorkspaceInvitation::factory()->for($this->workspace)->create(['email' => 'pending@example.com']);
        WorkspaceInvitation::factory()->for($this->workspace)->expired()->create();
        WorkspaceInvitation::factory()->for($this->workspace)->accepted()->create();
        WorkspaceInvitation::factory()->create();

        Sanctum::actingAs($this->workspace->owner);

        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $pending->id);
    }

    public function test_an_admin_can_revoke_an_invitation(): void
    {
        $invitation = WorkspaceInvitation::factory()->for($this->workspace)->create();
        Sanctum::actingAs($this->workspace->owner);

        $this->deleteJson($this->url("/{$invitation->id}"))->assertNoContent();

        $this->assertModelMissing($invitation);
    }

    public function test_invitations_from_other_workspaces_cannot_be_revoked(): void
    {
        $foreign = WorkspaceInvitation::factory()->create();
        Sanctum::actingAs($this->workspace->owner);

        $this->deleteJson($this->url("/{$foreign->id}"))->assertNotFound();

        $this->assertModelExists($foreign);
    }
}
