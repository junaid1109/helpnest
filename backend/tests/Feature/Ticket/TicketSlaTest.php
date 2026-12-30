<?php

namespace Tests\Feature\Ticket;

use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketSlaTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-30 09:00:00');
        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $agent = User::factory()->create();
        $this->workspace->members()->attach($agent->id, ['role' => 'agent']);
        Sanctum::actingAs($agent);
    }

    private function open(string $priority = 'high'): int
    {
        return $this->postJson('/api/v1/workspaces/acme/tickets', [
            'subject' => 'Checkout page is blank',
            'priority' => $priority,
            'customer' => ['email' => 'usman@northwind.test'],
        ])->assertCreated()->json('number');
    }

    private function ticket(int $number): Ticket
    {
        return Ticket::where('number', $number)->firstOrFail();
    }

    private function moveTo(int $number, string $status): void
    {
        $this->putJson("/api/v1/workspaces/acme/tickets/{$number}/status", ['status' => $status])->assertOk();
    }

    public function test_a_new_ticket_is_due_by_the_targets_of_its_priority(): void
    {
        $number = $this->open('high');

        $this->getJson("/api/v1/workspaces/acme/tickets/{$number}")
            ->assertOk()
            ->assertJsonPath('sla.first_response_due_at', '2026-12-30T13:00:00.000000Z')
            ->assertJsonPath('sla.resolution_due_at', '2026-12-31T09:00:00.000000Z')
            ->assertJsonPath('sla.paused', false);
    }

    public function test_the_workspace_own_targets_are_used(): void
    {
        SlaPolicy::create([
            'workspace_id' => $this->workspace->id,
            'priority' => 'urgent',
            'first_response_minutes' => 15,
            'resolution_minutes' => null,
        ]);

        $ticket = $this->ticket($this->open('urgent'));

        $this->assertEquals(Carbon::parse('2026-12-30 09:15:00'), $ticket->first_response_due_at);
        $this->assertNull($ticket->resolution_due_at);
    }

    public function test_changing_the_priority_moves_the_due_dates_from_when_it_was_opened(): void
    {
        $number = $this->open('low');
        Carbon::setTestNow('2026-12-30 10:00:00');

        $this->patchJson("/api/v1/workspaces/acme/tickets/{$number}", ['priority' => 'urgent'])->assertOk();

        $ticket = $this->ticket($number);
        $this->assertEquals(Carbon::parse('2026-12-30 10:00:00'), $ticket->first_response_due_at);
        $this->assertEquals(Carbon::parse('2026-12-30 13:00:00'), $ticket->resolution_due_at);
    }

    public function test_a_first_response_already_given_keeps_its_due_date(): void
    {
        $number = $this->open('low');
        $this->ticket($number)->forceFill(['first_responded_at' => now()])->save();

        $this->patchJson("/api/v1/workspaces/acme/tickets/{$number}", ['priority' => 'urgent'])->assertOk();

        $ticket = $this->ticket($number);
        $this->assertEquals(Carbon::parse('2026-12-31 09:00:00'), $ticket->first_response_due_at);
        $this->assertEquals(Carbon::parse('2026-12-30 13:00:00'), $ticket->resolution_due_at);
    }

    public function test_waiting_on_the_customer_stops_the_resolution_clock(): void
    {
        $number = $this->open('high');

        Carbon::setTestNow('2026-12-30 10:00:00');
        $this->moveTo($number, 'pending');
        $this->assertTrue($this->ticket($number)->sla_paused_at !== null);

        // Three hours waiting, then the customer answers.
        Carbon::setTestNow('2026-12-30 13:00:00');
        $this->moveTo($number, 'open');

        $ticket = $this->ticket($number);
        $this->assertNull($ticket->sla_paused_at);
        $this->assertSame(3 * 3600, $ticket->sla_paused_seconds);
        $this->assertEquals(Carbon::parse('2026-12-31 12:00:00'), $ticket->resolution_due_at);
        // The first response clock never stops.
        $this->assertEquals(Carbon::parse('2026-12-30 13:00:00'), $ticket->first_response_due_at);
    }

    public function test_moving_between_waiting_statuses_counts_the_pause_once(): void
    {
        $number = $this->open('high');

        Carbon::setTestNow('2026-12-30 10:00:00');
        $this->moveTo($number, 'pending');
        Carbon::setTestNow('2026-12-30 11:00:00');
        $this->moveTo($number, 'on_hold');
        Carbon::setTestNow('2026-12-30 12:00:00');
        $this->moveTo($number, 'open');

        $this->assertSame(2 * 3600, $this->ticket($number)->sla_paused_seconds);
    }

    public function test_reopening_a_solved_ticket_restarts_the_clock_without_the_time_it_was_solved(): void
    {
        $number = $this->open('high');

        Carbon::setTestNow('2026-12-30 11:00:00');
        $this->moveTo($number, 'solved');
        $this->getJson("/api/v1/workspaces/acme/tickets/{$number}")->assertJsonPath('sla.paused', true);

        Carbon::setTestNow('2026-12-30 15:00:00');
        $this->moveTo($number, 'open');

        $this->assertEquals(Carbon::parse('2026-12-31 13:00:00'), $this->ticket($number)->resolution_due_at);
    }

    public function test_closing_leaves_the_clock_where_it_stopped(): void
    {
        $number = $this->open('high');
        $this->moveTo($number, 'solved');
        Carbon::setTestNow('2027-01-05 09:00:00');

        $this->moveTo($number, 'closed');

        $ticket = $this->ticket($number);
        $this->assertSame(0, $ticket->sla_paused_seconds);
        $this->assertEquals(Carbon::parse('2026-12-31 09:00:00'), $ticket->resolution_due_at);
    }

    public function test_bulk_status_changes_move_the_clock_too(): void
    {
        $number = $this->open('high');

        $this->postJson('/api/v1/workspaces/acme/tickets/bulk', [
            'numbers' => [$number], 'action' => 'status', 'status' => 'pending',
        ])->assertOk();

        $this->assertNotNull($this->ticket($number)->sla_paused_at);
    }
}
