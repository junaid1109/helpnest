<?php

namespace Tests\Feature\Ticket;

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Models\Workspace;
use App\Services\TicketMessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketActivityTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $hina;

    private User $bilal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $this->hina = User::factory()->create(['name' => 'Hina']);
        $this->bilal = User::factory()->create(['name' => 'Bilal']);
        $this->workspace->members()->attach([
            $this->hina->id => ['role' => 'agent'],
            $this->bilal->id => ['role' => 'agent'],
        ]);
        Customer::factory()->for($this->workspace)->create(['email' => 'usman@northwind.test', 'name' => 'Usman Tariq']);

        Sanctum::actingAs($this->hina);
    }

    private function openTicket(): Ticket
    {
        $this->postJson('/api/v1/workspaces/acme/tickets', [
            'subject' => 'Checkout is blank',
            'priority' => 'normal',
            'customer' => ['email' => 'usman@northwind.test'],
        ])->assertCreated();

        return Ticket::sole();
    }

    private function summaries(Ticket $ticket): array
    {
        return collect($this->getJson("/api/v1/workspaces/acme/tickets/{$ticket->number}/activity")->assertOk()->json())
            ->pluck('summary')
            ->all();
    }

    public function test_the_history_tells_the_story_of_a_ticket(): void
    {
        $ticket = $this->openTicket();
        $url = "/api/v1/workspaces/acme/tickets/{$ticket->number}";

        $this->putJson("{$url}/assignee", ['assignee_id' => $this->bilal->id])->assertOk();
        $this->patchJson($url, ['priority' => 'urgent', 'subject' => 'Checkout is blank on Safari'])->assertOk();
        $this->putJson("{$url}/status", ['status' => 'solved'])->assertOk();
        $this->putJson("{$url}/assignee", ['assignee_id' => null])->assertOk();

        $this->assertSame([
            'Hina opened the ticket',
            'Hina assigned the ticket to Bilal',
            'Hina changed the subject and the priority from Normal to Urgent',
            'Hina changed the status from Open to Solved',
            'Hina unassigned Bilal',
        ], $this->summaries($ticket));
    }

    public function test_entries_record_the_actor_and_the_exact_changes(): void
    {
        $ticket = $this->openTicket();

        $this->putJson("/api/v1/workspaces/acme/tickets/{$ticket->number}/status", ['status' => 'pending'])->assertOk();

        $this->getJson("/api/v1/workspaces/acme/tickets/{$ticket->number}/activity")
            ->assertJsonPath('1.event', 'status_changed')
            ->assertJsonPath('1.actor.name', 'Hina')
            ->assertJsonPath('1.changes.status', ['from' => 'open', 'to' => 'pending']);
    }

    public function test_assigning_when_opening_is_logged(): void
    {
        $this->postJson('/api/v1/workspaces/acme/tickets', [
            'subject' => 'Refund',
            'assignee_id' => $this->bilal->id,
            'customer' => ['email' => 'usman@northwind.test'],
        ])->assertCreated();

        $this->assertSame(
            ['Hina opened the ticket', 'Hina assigned the ticket to Bilal'],
            $this->summaries(Ticket::sole()),
        );
    }

    public function test_changes_that_change_nothing_are_not_logged(): void
    {
        $ticket = $this->openTicket();
        $url = "/api/v1/workspaces/acme/tickets/{$ticket->number}";

        $this->patchJson($url, ['subject' => 'Checkout is blank'])->assertOk();
        $this->putJson("{$url}/status", ['status' => 'open'])->assertOk();
        $this->putJson("{$url}/assignee", ['assignee_id' => null])->assertOk();

        $this->assertSame(1, TicketActivity::count());
    }

    public function test_a_customer_reply_that_reopens_the_ticket_is_logged_without_an_actor(): void
    {
        $ticket = $this->openTicket();
        $this->putJson("/api/v1/workspaces/acme/tickets/{$ticket->number}/status", ['status' => 'solved'])->assertOk();

        app(TicketMessageService::class)->receiveFromCustomer($ticket->fresh(), 'Still broken.');

        $this->getJson("/api/v1/workspaces/acme/tickets/{$ticket->number}/activity")
            ->assertJsonPath('2.actor', null)
            ->assertJsonPath('2.summary', 'A customer reply changed the status from Solved to Open');
    }

    public function test_history_keeps_names_after_a_team_member_is_deleted(): void
    {
        $ticket = $this->openTicket();
        $this->putJson("/api/v1/workspaces/acme/tickets/{$ticket->number}/assignee", ['assignee_id' => $this->bilal->id])->assertOk();

        $this->bilal->delete();

        $this->assertSame('Hina assigned the ticket to Bilal', $this->summaries($ticket)[1]);
    }

    public function test_non_members_cannot_read_the_history(): void
    {
        $ticket = $this->openTicket();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/workspaces/acme/tickets/{$ticket->number}/activity")->assertNotFound();
    }
}
