<?php

namespace Tests\Feature\Ticket;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketApiTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $this->agent = User::factory()->create();
        $this->workspace->members()->attach($this->agent->id, ['role' => 'agent']);

        Sanctum::actingAs($this->agent);
    }

    public function test_an_agent_can_open_a_ticket_for_a_new_customer(): void
    {
        $this->postJson('/api/v1/workspaces/acme/tickets', [
            'subject' => 'Checkout page is blank',
            'priority' => 'urgent',
            'channel' => 'email',
            'customer' => ['email' => 'Usman@Northwind.test', 'name' => 'Usman Tariq'],
        ])
            ->assertCreated()
            ->assertJsonPath('number', 1)
            ->assertJsonPath('reference', '#1')
            ->assertJsonPath('status', 'open')
            ->assertJsonPath('priority', 'urgent')
            ->assertJsonPath('channel', 'email')
            ->assertJsonPath('customer.email', 'usman@northwind.test')
            ->assertJsonPath('assignee', null);

        $ticket = Ticket::sole();
        $this->assertSame($this->agent->id, $ticket->created_by);
        $this->assertNotNull($ticket->customer->last_contacted_at);
    }

    public function test_a_known_customer_email_is_reused(): void
    {
        $customer = Customer::factory()->for($this->workspace)->create(['email' => 'emma@brightlane.test']);

        $this->postJson('/api/v1/workspaces/acme/tickets', [
            'subject' => 'Second question',
            'customer' => ['email' => 'emma@brightlane.test'],
        ])->assertCreated()->assertJsonPath('customer.id', $customer->id);

        $this->assertSame(1, Customer::count());
    }

    public function test_a_ticket_can_be_opened_for_an_existing_customer_and_assigned(): void
    {
        $customer = Customer::factory()->for($this->workspace)->create();

        $this->postJson('/api/v1/workspaces/acme/tickets', [
            'subject' => 'Refund request',
            'customer_id' => $customer->id,
            'assignee_id' => $this->agent->id,
        ])
            ->assertCreated()
            ->assertJsonPath('priority', 'normal')
            ->assertJsonPath('channel', 'web')
            ->assertJsonPath('assignee.id', $this->agent->id);
    }

    public function test_assignee_and_customer_must_belong_to_the_workspace(): void
    {
        $outsider = User::factory()->create();
        $foreignCustomer = Customer::factory()->create();

        $this->postJson('/api/v1/workspaces/acme/tickets', [
            'subject' => 'Something',
            'customer_id' => $foreignCustomer->id,
            'assignee_id' => $outsider->id,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.assignee_id.0', 'The assignee must be a member of this workspace.')
            ->assertJsonPath('errors.customer_id.0', 'That customer does not belong to this workspace.');

        $this->assertSame(0, Ticket::count());
    }

    public function test_a_customer_is_required(): void
    {
        $this->postJson('/api/v1/workspaces/acme/tickets', ['subject' => 'Who is this from?'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer', 'customer_id']);
    }

    public function test_non_members_cannot_see_or_create_tickets(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/workspaces/acme/tickets')->assertNotFound();
        $this->postJson('/api/v1/workspaces/acme/tickets', ['subject' => 'x'])->assertNotFound();
    }

    public function test_the_list_is_paginated_and_sorted_by_urgency(): void
    {
        $low = Ticket::factory()->for($this->workspace)->priority(TicketPriority::Low)->create();
        $urgent = Ticket::factory()->for($this->workspace)->priority(TicketPriority::Urgent)->create();
        Ticket::factory()->count(3)->for($this->workspace)->priority(TicketPriority::Normal)->create();
        Ticket::factory()->create(); // another workspace

        $this->getJson('/api/v1/workspaces/acme/tickets?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $urgent->id)
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.last_page', 3);

        $this->getJson('/api/v1/workspaces/acme/tickets?per_page=2&page=3')
            ->assertJsonPath('data.0.id', $low->id);
    }

    public function test_it_filters_by_status_priority_and_assignee(): void
    {
        $colleague = User::factory()->create();
        $this->workspace->members()->attach($colleague->id, ['role' => 'agent']);

        $mine = Ticket::factory()->for($this->workspace)->assignedTo($this->agent)->priority(TicketPriority::High)->create();
        $theirs = Ticket::factory()->for($this->workspace)->assignedTo($colleague)->priority(TicketPriority::Low)->create();
        $waiting = Ticket::factory()->for($this->workspace)->unassigned()->status(TicketStatus::Pending)->priority(TicketPriority::High)->create();
        $done = Ticket::factory()->for($this->workspace)->unassigned()->status(TicketStatus::Solved)->priority(TicketPriority::Low)->create();

        $ids = fn (string $query) => collect($this->getJson("/api/v1/workspaces/acme/tickets?{$query}")->assertOk()->json('data'))
            ->pluck('id')->sort()->values()->all();

        $this->assertSame([$mine->id], $ids('assignee=me'));
        $this->assertSame([$theirs->id], $ids("assignee={$colleague->id}"));
        $this->assertSame([$waiting->id, $done->id], $ids('assignee=none'));
        $this->assertSame([$mine->id, $theirs->id, $waiting->id], $ids('status=active'));
        $this->assertSame([$waiting->id, $done->id], $ids('status=pending,solved'));
        $this->assertSame([$mine->id, $waiting->id], $ids('priority[]=high'));
        $this->assertSame([$waiting->id], $ids('assignee=none&status=active'));
    }

    public function test_it_searches_by_subject_or_number(): void
    {
        $billing = Ticket::factory()->for($this->workspace)->create(['subject' => 'Invoice has the wrong tax rate']);
        $other = Ticket::factory()->for($this->workspace)->create(['subject' => 'Login loop']);

        $this->getJson('/api/v1/workspaces/acme/tickets?q=INVOICE')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $billing->id);
        $this->getJson('/api/v1/workspaces/acme/tickets?q=%23'.$other->number)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other->id);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->getJson('/api/v1/workspaces/acme/tickets?status=done&assignee=someone&per_page=500')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status.0', 'assignee', 'per_page']);
    }
}
