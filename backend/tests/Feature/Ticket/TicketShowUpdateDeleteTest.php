<?php

namespace Tests\Feature\Ticket;

use App\Enums\TicketPriority;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketShowUpdateDeleteTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $this->agent = User::factory()->create(['name' => 'Bilal']);
        $this->workspace->members()->attach($this->agent->id, ['role' => 'agent']);

        $this->ticket = Ticket::factory()
            ->forCustomer(Customer::factory()->for($this->workspace)->create())
            ->priority(TicketPriority::Normal)
            ->create(['subject' => 'Login loop', 'created_by' => $this->agent->id]);
    }

    private function url(?int $number = null): string
    {
        return '/api/v1/workspaces/acme/tickets/'.($number ?? $this->ticket->number);
    }

    public function test_a_member_can_view_a_ticket_by_its_number(): void
    {
        Sanctum::actingAs($this->agent);

        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('id', $this->ticket->id)
            ->assertJsonPath('reference', '#1')
            ->assertJsonPath('customer.id', $this->ticket->customer_id)
            ->assertJsonPath('created_by.name', 'Bilal');
    }

    public function test_ticket_numbers_are_looked_up_inside_the_workspace_only(): void
    {
        $other = Workspace::factory()->create(['slug' => 'globex']);
        $other->members()->attach($this->agent->id, ['role' => 'agent']);
        Ticket::factory()->for($other)->count(2)->create();
        Sanctum::actingAs($this->agent);

        $this->getJson($this->url(2))->assertNotFound();
        $this->getJson('/api/v1/workspaces/globex/tickets/2')->assertOk();
    }

    public function test_non_members_get_a_not_found(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson($this->url())->assertNotFound();
        $this->patchJson($this->url(), ['subject' => 'Hijacked'])->assertNotFound();
        $this->deleteJson($this->url())->assertNotFound();
    }

    public function test_a_member_can_edit_subject_priority_channel_and_customer(): void
    {
        $customer = Customer::factory()->for($this->workspace)->create();
        Sanctum::actingAs($this->agent);

        $this->patchJson($this->url(), [
            'subject' => 'Login loop on Safari',
            'priority' => 'high',
            'channel' => 'chat',
            'customer_id' => $customer->id,
        ])
            ->assertOk()
            ->assertJsonPath('subject', 'Login loop on Safari')
            ->assertJsonPath('priority', 'high')
            ->assertJsonPath('channel', 'chat')
            ->assertJsonPath('customer.id', $customer->id);

        $this->assertSame(3, $this->ticket->fresh()->priority_weight);
    }

    public function test_status_assignee_and_number_cannot_be_changed_here(): void
    {
        Sanctum::actingAs($this->agent);

        $this->patchJson($this->url(), ['status' => 'closed', 'assignee_id' => $this->agent->id, 'number' => 99])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'assignee_id', 'number']);
    }

    public function test_a_customer_from_another_workspace_is_rejected(): void
    {
        Sanctum::actingAs($this->agent);

        $this->patchJson($this->url(), ['customer_id' => Customer::factory()->create()->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.customer_id.0', 'That customer does not belong to this workspace.');
    }

    public function test_agents_cannot_delete_tickets(): void
    {
        Sanctum::actingAs($this->agent);

        $this->deleteJson($this->url())
            ->assertForbidden()
            ->assertJsonPath('message', 'Only owners and admins can delete tickets.');

        $this->assertNotSoftDeleted($this->ticket);
    }

    public function test_an_admin_soft_deletes_a_ticket_and_it_disappears(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->deleteJson($this->url())->assertNoContent();

        $this->assertSoftDeleted($this->ticket);
        $this->getJson($this->url())->assertNotFound();
        $this->getJson('/api/v1/workspaces/acme/tickets')->assertJsonPath('meta.total', 0);
    }
}
