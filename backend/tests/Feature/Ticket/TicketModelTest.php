<?php

namespace Tests\Feature\Ticket;

use App\Enums\TicketChannel;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_ticket_gets_sensible_defaults(): void
    {
        $workspace = Workspace::factory()->create();

        $ticket = Ticket::create(['workspace_id' => $workspace->id, 'subject' => 'Cannot log in'])->fresh();

        $this->assertSame(1, $ticket->number);
        $this->assertSame('#1', $ticket->reference);
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertSame(TicketPriority::Normal, $ticket->priority);
        $this->assertSame(TicketChannel::Web, $ticket->channel);
        $this->assertTrue($ticket->isActive());
    }

    public function test_numbers_count_up_separately_for_each_workspace(): void
    {
        [$acme, $globex] = Workspace::factory()->count(2)->create();

        $acmeNumbers = Ticket::factory()->count(3)->for($acme)->create()->pluck('number')->all();
        $globexNumbers = Ticket::factory()->count(2)->for($globex)->create()->pluck('number')->all();

        $this->assertSame([1, 2, 3], $acmeNumbers);
        $this->assertSame([1, 2], $globexNumbers);
        $this->assertSame(3, $acme->fresh()->ticket_counter);
    }

    public function test_numbers_are_not_reused_after_a_ticket_is_deleted(): void
    {
        $workspace = Workspace::factory()->create();
        $first = Ticket::factory()->for($workspace)->create();
        $second = Ticket::factory()->for($workspace)->create();

        $second->delete();
        $first->forceDelete();

        $this->assertSame(3, Ticket::factory()->for($workspace)->create()->number);
        $this->assertSoftDeleted($second);
    }

    public function test_a_number_cannot_appear_twice_in_one_workspace(): void
    {
        $ticket = Ticket::factory()->create();

        $this->expectException(QueryException::class);

        Ticket::factory()->for($ticket->workspace)->create(['number' => $ticket->number]);
    }

    public function test_priority_weight_follows_the_priority(): void
    {
        $ticket = Ticket::factory()->priority(TicketPriority::Low)->create();
        $this->assertSame(1, $ticket->fresh()->priority_weight);

        $ticket->update(['priority' => TicketPriority::Urgent]);
        $this->assertSame(4, $ticket->fresh()->priority_weight);
    }

    public function test_scopes_find_active_unassigned_and_assigned_tickets(): void
    {
        $workspace = Workspace::factory()->create();
        $agent = User::factory()->create();

        $mine = Ticket::factory()->for($workspace)->assignedTo($agent)->create();
        $waiting = Ticket::factory()->for($workspace)->unassigned()->status(TicketStatus::Pending)->create();
        Ticket::factory()->for($workspace)->unassigned()->status(TicketStatus::Solved)->create();

        $tickets = $workspace->tickets();

        $this->assertEqualsCanonicalizing([$mine->id, $waiting->id], (clone $tickets)->active()->pluck('id')->all());
        $this->assertSame([$waiting->id], (clone $tickets)->active()->unassigned()->pluck('id')->all());
        $this->assertSame([$mine->id], (clone $tickets)->assignedTo($agent)->pluck('id')->all());
    }

    public function test_by_urgency_puts_urgent_and_older_tickets_first(): void
    {
        $workspace = Workspace::factory()->create();

        $normalOld = Ticket::factory()->for($workspace)->priority(TicketPriority::Normal)->create(['created_at' => now()->subDay()]);
        $urgent = Ticket::factory()->for($workspace)->priority(TicketPriority::Urgent)->create();
        $normalNew = Ticket::factory()->for($workspace)->priority(TicketPriority::Normal)->create();

        $this->assertSame(
            [$urgent->id, $normalOld->id, $normalNew->id],
            $workspace->tickets()->byUrgency()->pluck('id')->all(),
        );
    }

    public function test_closed_factory_state_sets_timestamps(): void
    {
        $ticket = Ticket::factory()->status(TicketStatus::Closed)->create();

        $this->assertNotNull($ticket->solved_at);
        $this->assertNotNull($ticket->closed_at);
        $this->assertFalse($ticket->isActive());
    }

    public function test_removing_an_agent_keeps_their_tickets_unassigned(): void
    {
        $agent = User::factory()->create();
        $ticket = Ticket::factory()->assignedTo($agent)->create(['created_by' => $agent->id]);

        $agent->delete();

        $ticket->refresh();
        $this->assertNull($ticket->assignee_id);
        $this->assertNull($ticket->created_by);
    }
}
