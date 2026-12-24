<?php

namespace Tests\Feature\Ticket;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BulkTicketTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $this->agent = User::factory()->create();
        $this->colleague = User::factory()->create();
        $this->workspace->members()->attach([
            $this->agent->id => ['role' => 'agent'],
            $this->colleague->id => ['role' => 'agent'],
        ]);

        Sanctum::actingAs($this->agent);
    }

    private function bulk(array $payload)
    {
        return $this->postJson('/api/v1/workspaces/acme/tickets/bulk', $payload);
    }

    public function test_tickets_can_be_assigned_in_bulk(): void
    {
        [$a, $b] = Ticket::factory()->for($this->workspace)->unassigned()->count(2)->create();

        $this->bulk(['numbers' => [$a->number, $b->number], 'action' => 'assign', 'assignee_id' => $this->colleague->id])
            ->assertOk()
            ->assertJson(['updated' => [$a->number, $b->number], 'skipped' => []]);

        $this->assertSame($this->colleague->id, $a->fresh()->assignee_id);
        $this->assertSame($this->colleague->id, $b->fresh()->assignee_id);
        $this->assertSame(2, TicketActivity::where('event', 'assigned')->count());
    }

    public function test_me_and_null_work_for_bulk_assignment(): void
    {
        $ticket = Ticket::factory()->for($this->workspace)->assignedTo($this->colleague)->create();

        $this->bulk(['numbers' => [$ticket->number], 'action' => 'assign', 'assignee_id' => 'me'])->assertOk();
        $this->assertSame($this->agent->id, $ticket->fresh()->assignee_id);

        $this->bulk(['numbers' => [$ticket->number], 'action' => 'assign', 'assignee_id' => null])->assertOk();
        $this->assertNull($ticket->fresh()->assignee_id);
    }

    public function test_a_status_change_skips_tickets_that_cannot_take_it(): void
    {
        $open = Ticket::factory()->for($this->workspace)->create();
        $closed = Ticket::factory()->for($this->workspace)->status(TicketStatus::Closed)->create();

        $this->bulk(['numbers' => [$open->number, $closed->number, 999], 'action' => 'status', 'status' => 'pending'])
            ->assertOk()
            ->assertJsonPath('updated', [$open->number])
            ->assertJsonPath('skipped.0', ['number' => $closed->number, 'reason' => 'Closed tickets cannot change status.'])
            ->assertJsonPath('skipped.1', ['number' => 999, 'reason' => 'Ticket not found.']);

        $this->assertSame(TicketStatus::Pending, $open->fresh()->status);
        $this->assertSame(TicketStatus::Closed, $closed->fresh()->status);
    }

    public function test_close_solves_active_tickets_first_and_logs_both_steps(): void
    {
        $open = Ticket::factory()->for($this->workspace)->create();
        $solved = Ticket::factory()->for($this->workspace)->status(TicketStatus::Solved)->create();
        $closed = Ticket::factory()->for($this->workspace)->status(TicketStatus::Closed)->create();

        $this->bulk(['numbers' => [$open->number, $solved->number, $closed->number], 'action' => 'close'])
            ->assertOk()
            ->assertJsonPath('updated', [$open->number, $solved->number, $closed->number]);

        foreach ([$open, $solved, $closed] as $ticket) {
            $this->assertSame(TicketStatus::Closed, $ticket->fresh()->status);
        }
        $this->assertNotNull($open->fresh()->solved_at);
        $this->assertSame(2, $open->activities()->count());
        $this->assertSame(1, $solved->activities()->count());
    }

    public function test_tickets_from_another_workspace_are_never_touched(): void
    {
        $foreign = Ticket::factory()->create(['number' => 1]);
        $mine = Ticket::factory()->for($this->workspace)->create();
        $this->assertSame(1, $mine->number);

        $this->bulk(['numbers' => [1], 'action' => 'close'])->assertOk()->assertJsonPath('updated', [1]);

        $this->assertSame(TicketStatus::Closed, $mine->fresh()->status);
        $this->assertSame(TicketStatus::Open, $foreign->fresh()->status);
    }

    public function test_input_is_validated(): void
    {
        $outsider = User::factory()->create();

        $this->bulk(['numbers' => [], 'action' => 'archive'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['numbers', 'action']);

        $this->bulk(['numbers' => [1, 1], 'action' => 'assign', 'assignee_id' => $outsider->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['numbers.0', 'assignee_id']);

        $this->bulk(['numbers' => [1], 'action' => 'status'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->bulk(['numbers' => range(1, 101), 'action' => 'close'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.numbers.0', 'Pick at most 100 tickets at a time.');
    }

    public function test_non_members_get_a_not_found(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->bulk(['numbers' => [1], 'action' => 'close'])->assertNotFound();
    }
}
