<?php

namespace Tests\Feature\Ticket;

use App\Enums\TicketEvent;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AutoCloseTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-31 12:00:00');
        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
    }

    private function solvedTicket(Workspace $workspace, string $solvedAt): Ticket
    {
        return Ticket::factory()
            ->forCustomer(Customer::factory()->for($workspace)->create())
            ->create(['status' => TicketStatus::Solved, 'solved_at' => $solvedAt]);
    }

    public function test_new_workspaces_close_solved_tickets_after_a_week(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->getJson('/api/v1/workspaces/acme')->assertOk()->assertJsonPath('auto_close_after_days', 7);
        $this->postJson('/api/v1/workspaces', ['name' => 'Globex Support', 'slug' => 'globex'])
            ->assertCreated()
            ->assertJsonPath('auto_close_after_days', 7);
    }

    public function test_solved_tickets_close_once_they_have_waited_long_enough(): void
    {
        $due = $this->solvedTicket($this->workspace, '2026-12-24 12:00:00');
        $recent = $this->solvedTicket($this->workspace, '2026-12-24 12:01:00');
        $open = Ticket::factory()->forCustomer(Customer::factory()->for($this->workspace)->create())->create();

        $this->artisan('helpnest:close-solved-tickets')
            ->expectsOutput('Closed 1 solved tickets.')
            ->assertSuccessful();

        $this->assertSame(TicketStatus::Closed, $due->fresh()->status);
        $this->assertNotNull($due->fresh()->closed_at);
        $this->assertSame(TicketStatus::Solved, $recent->fresh()->status);
        $this->assertSame(TicketStatus::Open, $open->fresh()->status);

        $history = TicketActivity::where('ticket_id', $due->id)->where('event', TicketEvent::StatusChanged)->sole();
        $this->assertNull($history->user_id);
        $this->assertSame(['status' => ['from' => 'solved', 'to' => 'closed']], $history->changes);
    }

    public function test_each_workspace_uses_its_own_wait(): void
    {
        $this->workspace->update(['auto_close_after_days' => 2]);
        $quick = $this->solvedTicket($this->workspace, '2026-12-29 11:00:00');

        $never = Workspace::factory()->create(['auto_close_after_days' => null]);
        $kept = $this->solvedTicket($never, '2026-01-01 00:00:00');

        $this->artisan('helpnest:close-solved-tickets')->assertSuccessful();

        $this->assertSame(TicketStatus::Closed, $quick->fresh()->status);
        $this->assertSame(TicketStatus::Solved, $kept->fresh()->status);
    }

    public function test_an_admin_can_change_or_turn_off_the_wait(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->patchJson('/api/v1/workspaces/acme', ['auto_close_after_days' => 3])
            ->assertOk()
            ->assertJsonPath('auto_close_after_days', 3);
        $this->patchJson('/api/v1/workspaces/acme', ['auto_close_after_days' => null])
            ->assertOk()
            ->assertJsonPath('auto_close_after_days', null);

        $this->patchJson('/api/v1/workspaces/acme', ['auto_close_after_days' => 0])
            ->assertJsonValidationErrors(['auto_close_after_days' => 'Solved tickets need at least a day before they close.']);
        $this->patchJson('/api/v1/workspaces/acme', ['auto_close_after_days' => 91])
            ->assertJsonValidationErrors(['auto_close_after_days' => 'Solved tickets can wait at most 90 days before they close.']);
    }

    public function test_agents_cannot_change_the_wait(): void
    {
        $agent = User::factory()->create();
        $this->workspace->members()->attach($agent->id, ['role' => 'agent']);
        Sanctum::actingAs($agent);

        $this->patchJson('/api/v1/workspaces/acme', ['auto_close_after_days' => 1])->assertForbidden();
    }

    public function test_the_check_runs_every_hour(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('helpnest:close-solved-tickets')
            ->assertSuccessful();
    }
}
