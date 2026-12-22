<?php

namespace Tests\Feature\Ticket;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    private User $colleague;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $this->agent = User::factory()->create(['name' => 'Hina']);
        $this->colleague = User::factory()->create(['name' => 'Bilal']);
        $this->workspace->members()->attach([
            $this->agent->id => ['role' => 'agent'],
            $this->colleague->id => ['role' => 'agent'],
        ]);
        $this->ticket = Ticket::factory()->for($this->workspace)->unassigned()->create();

        Sanctum::actingAs($this->agent);
    }

    private function assign(mixed $assignee)
    {
        return $this->putJson("/api/v1/workspaces/acme/tickets/{$this->ticket->number}/assignee", ['assignee_id' => $assignee]);
    }

    public function test_a_ticket_can_be_assigned_to_a_member(): void
    {
        $this->assign($this->colleague->id)
            ->assertOk()
            ->assertJsonPath('assignee.id', $this->colleague->id)
            ->assertJsonPath('assignee.name', 'Bilal');

        $this->assertSame($this->colleague->id, $this->ticket->fresh()->assignee_id);
    }

    public function test_me_assigns_the_ticket_to_yourself(): void
    {
        $this->assign('me')->assertOk()->assertJsonPath('assignee.id', $this->agent->id);
    }

    public function test_null_unassigns_the_ticket(): void
    {
        $this->ticket->update(['assignee_id' => $this->colleague->id]);

        $this->assign(null)->assertOk()->assertJsonPath('assignee', null);

        $this->assertNull($this->ticket->fresh()->assignee_id);
    }

    public function test_the_assignee_must_be_a_member_of_this_workspace(): void
    {
        $elsewhere = Workspace::factory()->create();
        $outsider = User::factory()->create();
        $elsewhere->members()->attach($outsider->id, ['role' => 'agent']);

        $this->assign($outsider->id)
            ->assertUnprocessable()
            ->assertJsonPath('errors.assignee_id.0', 'The assignee must be a member of this workspace.');

        $this->assign(999_999)->assertUnprocessable()->assertJsonValidationErrors('assignee_id');
        $this->assertNull($this->ticket->fresh()->assignee_id);
    }

    public function test_the_assignee_field_is_required(): void
    {
        $this->putJson("/api/v1/workspaces/acme/tickets/{$this->ticket->number}/assignee", [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.assignee_id.0', 'Give the member to assign, or null to unassign.');
    }

    public function test_assigning_the_same_person_again_changes_nothing(): void
    {
        $this->ticket->update(['assignee_id' => $this->colleague->id]);
        $this->travel(1)->hour();
        $before = $this->ticket->fresh()->updated_at;

        $this->assign($this->colleague->id)->assertOk();

        $this->assertEquals($before, $this->ticket->fresh()->updated_at);
    }

    public function test_the_service_also_refuses_non_members(): void
    {
        $this->expectException(ValidationException::class);

        app(TicketService::class)->assign($this->ticket, User::factory()->create());
    }

    public function test_non_members_cannot_assign(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->assign('me')->assertNotFound();
    }

    public function test_removing_a_member_returns_their_tickets_to_the_queue(): void
    {
        $theirs = Ticket::factory()->for($this->workspace)->assignedTo($this->colleague)->count(2)->create();
        $mine = Ticket::factory()->for($this->workspace)->assignedTo($this->agent)->create();
        $elsewhere = Ticket::factory()->assignedTo($this->colleague)->status(TicketStatus::Open)->create();

        Sanctum::actingAs($this->workspace->owner);
        $this->deleteJson("/api/v1/workspaces/acme/members/{$this->colleague->id}")->assertNoContent();

        foreach ($theirs as $ticket) {
            $this->assertNull($ticket->fresh()->assignee_id);
        }
        $this->assertSame($this->agent->id, $mine->fresh()->assignee_id);
        $this->assertSame($this->colleague->id, $elsewhere->fresh()->assignee_id);
    }
}
