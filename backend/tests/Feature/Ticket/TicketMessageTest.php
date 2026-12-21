<?php

namespace Tests\Feature\Ticket;

use App\Enums\MessageType;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Models\Workspace;
use App\Services\TicketMessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketMessageTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $this->agent = User::factory()->create(['name' => 'Hina']);
        $this->workspace->members()->attach($this->agent->id, ['role' => 'agent']);

        $customer = Customer::factory()->for($this->workspace)->create(['name' => 'Usman Tariq']);
        $this->ticket = Ticket::factory()->forCustomer($customer)->create(['updated_at' => now()->subDay()]);
    }

    private function url(): string
    {
        return "/api/v1/workspaces/acme/tickets/{$this->ticket->number}/messages";
    }

    public function test_an_agent_can_reply_and_it_sets_the_first_response_time(): void
    {
        Sanctum::actingAs($this->agent);

        $this->postJson($this->url(), ['body' => "  Thanks, we're looking into it.  "])
            ->assertCreated()
            ->assertJsonPath('type', 'reply')
            ->assertJsonPath('body', "Thanks, we're looking into it.")
            ->assertJsonPath('author.type', 'agent')
            ->assertJsonPath('author.name', 'Hina');

        $ticket = $this->ticket->fresh();
        $this->assertNotNull($ticket->first_responded_at);
        $this->assertTrue($ticket->updated_at->isToday());
    }

    public function test_the_first_response_time_is_not_moved_by_later_replies(): void
    {
        Sanctum::actingAs($this->agent);
        $this->postJson($this->url(), ['body' => 'First'])->assertCreated();
        $first = $this->ticket->fresh()->first_responded_at;

        $this->travel(2)->hours();
        $this->postJson($this->url(), ['body' => 'Second'])->assertCreated();

        $this->assertEquals($first, $this->ticket->fresh()->first_responded_at);
    }

    public function test_an_internal_note_does_not_count_as_a_response(): void
    {
        Sanctum::actingAs($this->agent);

        $this->postJson($this->url(), ['type' => 'note', 'body' => 'Customer is on the old plan.'])
            ->assertCreated()
            ->assertJsonPath('type', 'note');

        $this->assertNull($this->ticket->fresh()->first_responded_at);
    }

    public function test_closed_tickets_take_notes_but_not_replies(): void
    {
        $this->ticket->update(['status' => TicketStatus::Closed]);
        Sanctum::actingAs($this->agent);

        $this->postJson($this->url(), ['body' => 'Hello again'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');

        $this->postJson($this->url(), ['type' => 'note', 'body' => 'Followed up by phone'])->assertCreated();
    }

    public function test_body_is_required_and_type_must_be_known(): void
    {
        Sanctum::actingAs($this->agent);

        $this->postJson($this->url(), ['type' => 'shout', 'body' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type', 'body']);
    }

    public function test_the_conversation_lists_oldest_first_with_authors(): void
    {
        $service = app(TicketMessageService::class);
        $service->receiveFromCustomer($this->ticket, 'My checkout is broken.');
        $this->travel(1)->minutes();
        $service->postFromAgent($this->ticket, $this->agent, MessageType::Note, 'Looks like the Safari bug.');
        $this->travel(1)->minutes();
        $service->postFromAgent($this->ticket, $this->agent, MessageType::Reply, 'Fixed, please try again.');

        Sanctum::actingAs($this->agent);

        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonCount(3)
            ->assertJsonPath('0.author.type', 'customer')
            ->assertJsonPath('0.author.name', 'Usman Tariq')
            ->assertJsonPath('1.type', 'note')
            ->assertJsonPath('2.body', 'Fixed, please try again.');

        $this->getJson($this->url().'?type=reply')
            ->assertOk()
            ->assertJsonCount(2);
    }

    public function test_the_public_scope_hides_notes(): void
    {
        TicketMessage::factory()->for($this->ticket)->create();
        TicketMessage::factory()->for($this->ticket)->note()->create();
        TicketMessage::factory()->for($this->ticket)->fromCustomer()->create();

        $this->assertSame(2, $this->ticket->messages()->public()->count());
        $this->assertSame(3, $this->ticket->messages()->count());
    }

    public function test_messages_of_deleted_team_members_stay_readable(): void
    {
        $former = User::factory()->create();
        TicketMessage::factory()->for($this->ticket)->create(['user_id' => $former->id, 'body' => 'Old answer']);
        $former->delete();
        Sanctum::actingAs($this->agent);

        $this->getJson($this->url())
            ->assertJsonPath('0.body', 'Old answer')
            ->assertJsonPath('0.author.name', 'Former team member');
    }

    public function test_non_members_cannot_read_or_post(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson($this->url())->assertNotFound();
        $this->postJson($this->url(), ['body' => 'Hi'])->assertNotFound();
    }
}
