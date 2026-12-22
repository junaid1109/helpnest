<?php

namespace Tests\Feature\Ticket;

use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use App\Services\TicketMessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketStatusTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $this->agent = User::factory()->create();
        $this->workspace->members()->attach($this->agent->id, ['role' => 'agent']);
        $this->ticket = Ticket::factory()
            ->forCustomer(Customer::factory()->for($this->workspace)->create())
            ->create();

        Sanctum::actingAs($this->agent);
    }

    private function moveTo(string $status)
    {
        return $this->putJson("/api/v1/workspaces/acme/tickets/{$this->ticket->number}/status", ['status' => $status]);
    }

    public function test_an_open_ticket_can_be_put_on_pending(): void
    {
        $this->moveTo('pending')
            ->assertOk()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('next_statuses', ['open', 'on_hold', 'solved']);
    }

    public function test_solving_records_the_time_and_closing_follows_it(): void
    {
        $this->moveTo('solved')->assertOk()->assertJsonPath('next_statuses', ['open', 'closed']);
        $this->assertNotNull($this->ticket->fresh()->solved_at);

        $this->moveTo('closed')->assertOk()->assertJsonPath('next_statuses', []);
        $ticket = $this->ticket->fresh();
        $this->assertNotNull($ticket->closed_at);
        $this->assertNotNull($ticket->solved_at);
    }

    public function test_reopening_a_solved_ticket_clears_the_solved_time(): void
    {
        $this->moveTo('solved')->assertOk();

        $this->moveTo('open')->assertOk();

        $this->assertNull($this->ticket->fresh()->solved_at);
    }

    public function test_an_open_ticket_cannot_be_closed_without_being_solved(): void
    {
        $this->moveTo('closed')
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'A ticket that is open cannot become closed. It can become: pending, on hold, solved.');

        $this->assertSame(TicketStatus::Open, $this->ticket->fresh()->status);
    }

    public function test_closed_tickets_are_final(): void
    {
        $this->ticket->update(['status' => TicketStatus::Closed]);

        $this->moveTo('open')
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'Closed tickets cannot change status.');
    }

    public function test_setting_the_same_status_is_a_no_op(): void
    {
        $this->moveTo('open')->assertOk()->assertJsonPath('status', 'open');
    }

    public function test_unknown_statuses_are_rejected(): void
    {
        $this->moveTo('archived')->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_non_members_cannot_change_status(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->moveTo('pending')->assertNotFound();
    }

    public function test_a_customer_reply_reopens_pending_and_solved_tickets(): void
    {
        $messages = app(TicketMessageService::class);

        $this->moveTo('pending')->assertOk();
        $messages->receiveFromCustomer($this->ticket->fresh(), 'Here are the screenshots.');
        $this->assertSame(TicketStatus::Open, $this->ticket->fresh()->status);

        $this->moveTo('solved')->assertOk();
        $messages->receiveFromCustomer($this->ticket->fresh(), 'Still broken, sorry.');
        $ticket = $this->ticket->fresh();
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertNull($ticket->solved_at);
    }

    public function test_a_customer_reply_leaves_on_hold_tickets_alone(): void
    {
        $this->moveTo('on_hold')->assertOk();

        app(TicketMessageService::class)->receiveFromCustomer($this->ticket->fresh(), 'Any news?');

        $this->assertSame(TicketStatus::OnHold, $this->ticket->fresh()->status);
    }
}
