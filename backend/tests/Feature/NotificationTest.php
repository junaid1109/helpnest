<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use App\Services\TicketMessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $lead;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme', 'name' => 'Acme Support']);
        $this->lead = $this->workspace->owner;
        $this->agent = User::factory()->create(['name' => 'Bilal Raza']);
        $this->workspace->members()->attach($this->agent->id, ['role' => 'agent']);
    }

    private function ticket(array $attributes = []): Ticket
    {
        return Ticket::factory()
            ->forCustomer(Customer::factory()->for($this->workspace)->create(['name' => 'Usman Tariq']))
            ->create(['subject' => 'Checkout page is blank', ...$attributes]);
    }

    private function assign(Ticket $ticket, ?int $assigneeId)
    {
        return $this->putJson("/api/v1/workspaces/acme/tickets/{$ticket->number}/assignee", ['assignee_id' => $assigneeId]);
    }

    public function test_a_member_hears_when_someone_assigns_them_a_ticket(): void
    {
        $ticket = $this->ticket();
        Sanctum::actingAs($this->lead);
        $this->assign($ticket, $this->agent->id)->assertOk();

        Sanctum::actingAs($this->agent);
        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.type', 'ticket.assigned')
            ->assertJsonPath('data.0.read_at', null)
            ->assertJsonPath('data.0.data.workspace', ['slug' => 'acme', 'name' => 'Acme Support'])
            ->assertJsonPath('data.0.data.ticket.number', $ticket->number)
            ->assertJsonPath('data.0.data.ticket.subject', 'Checkout page is blank')
            ->assertJsonPath('data.0.data.message', "{$this->lead->name} assigned {$ticket->reference} to you");
    }

    public function test_taking_a_ticket_yourself_sends_nothing(): void
    {
        $ticket = $this->ticket();
        Sanctum::actingAs($this->agent);

        $this->assign($ticket, $this->agent->id)->assertOk();

        $this->assertSame(0, $this->agent->notifications()->count());
    }

    public function test_unassigning_sends_nothing(): void
    {
        $ticket = $this->ticket(['assignee_id' => $this->agent->id]);
        Sanctum::actingAs($this->lead);

        $this->assign($ticket, null)->assertOk();

        $this->assertSame(0, $this->agent->notifications()->count());
    }

    public function test_tickets_created_for_someone_and_round_robin_picks_notify_them(): void
    {
        Sanctum::actingAs($this->lead);
        $this->postJson('/api/v1/workspaces/acme/tickets', [
            'subject' => 'Refund please',
            'assignee_id' => $this->agent->id,
            'customer' => ['email' => 'usman@northwind.test'],
        ])->assertCreated();

        $this->workspace->forceFill(['auto_assign' => true])->save();
        $this->workspace->members()->updateExistingPivot($this->lead->id, ['available' => false]);
        $this->postJson('/api/v1/workspaces/acme/tickets', [
            'subject' => 'Invoice missing',
            'customer' => ['email' => 'usman@northwind.test'],
        ])->assertCreated();

        $messages = $this->agent->notifications()->oldest()->get()->pluck('data.message')->all();
        $this->assertSame([
            "{$this->lead->name} assigned #1 to you",
            '#2 was assigned to you',
        ], $messages);
    }

    public function test_the_assignee_hears_when_the_customer_writes_back(): void
    {
        $ticket = $this->ticket(['assignee_id' => $this->agent->id]);

        app(TicketMessageService::class)->receiveFromCustomer($ticket, str_repeat('Still broken after the update. ', 10));

        $notification = $this->agent->notifications()->sole();
        $this->assertSame('ticket.customer_replied', $notification->type);
        $this->assertSame('Usman Tariq replied on '.$ticket->reference, $notification->data['message']);
        $this->assertSame('Usman Tariq', $notification->data['customer']);
        $this->assertStringStartsWith('Still broken after the update.', $notification->data['excerpt']);
        $this->assertLessThanOrEqual(143, mb_strlen($notification->data['excerpt']));
    }

    public function test_a_customer_reply_on_an_unassigned_ticket_notifies_nobody(): void
    {
        app(TicketMessageService::class)->receiveFromCustomer($this->ticket(), 'Hello?');

        $this->assertSame(0, $this->agent->notifications()->count() + $this->lead->notifications()->count());
    }

    public function test_notifications_can_be_read_one_at_a_time_or_all_together(): void
    {
        foreach (range(1, 3) as $i) {
            app(TicketMessageService::class)->receiveFromCustomer($this->ticket(['assignee_id' => $this->agent->id]), "Message {$i}");
        }
        Sanctum::actingAs($this->agent);

        $id = $this->agent->notifications()->latest()->first()->id;
        $this->postJson("/api/v1/notifications/{$id}/read")->assertOk()->assertJsonPath('id', $id);
        $this->assertNotNull($this->agent->notifications()->find($id)->read_at);

        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 2);
        $this->getJson('/api/v1/notifications?unread=1')->assertOk()->assertJsonCount(2, 'data');

        $this->postJson('/api/v1/notifications/read-all')->assertNoContent();
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('unread_count', 0);
        $this->getJson('/api/v1/notifications')->assertJsonCount(3, 'data');
    }

    public function test_nobody_can_read_someone_elses_notifications(): void
    {
        app(TicketMessageService::class)->receiveFromCustomer($this->ticket(['assignee_id' => $this->agent->id]), 'Hi');
        $id = $this->agent->notifications()->first()->id;

        Sanctum::actingAs($this->lead);
        $this->postJson("/api/v1/notifications/{$id}/read")->assertNotFound();
        $this->getJson('/api/v1/notifications')->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/notifications/read-all')->assertNoContent();

        $this->assertNull($this->agent->notifications()->first()->read_at);
    }

    public function test_guests_get_a_401(): void
    {
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
    }
}
