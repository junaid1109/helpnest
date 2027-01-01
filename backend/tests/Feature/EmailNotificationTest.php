<?php

namespace Tests\Feature;

use App\Mail\CustomerRepliedMail;
use App\Mail\TicketAssignedMail;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use App\Services\TicketMessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmailNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['app.frontend_url' => 'https://app.helpnest.test/']);
        $this->workspace = Workspace::factory()->create(['slug' => 'acme', 'name' => 'Acme Support']);
        $this->agent = User::factory()->create(['email' => 'bilal@helpnest.test']);
        $this->workspace->members()->attach($this->agent->id, ['role' => 'agent']);
    }

    private function ticket(array $attributes = []): Ticket
    {
        return Ticket::factory()
            ->forCustomer(Customer::factory()->for($this->workspace)->create(['name' => 'Usman Tariq']))
            ->create(['subject' => 'Checkout page is blank', ...$attributes]);
    }

    private function assignAsOwner(Ticket $ticket): void
    {
        Sanctum::actingAs($this->workspace->owner);
        $this->putJson("/api/v1/workspaces/acme/tickets/{$ticket->number}/assignee", ['assignee_id' => $this->agent->id])
            ->assertOk();
    }

    public function test_an_assignment_queues_an_email_with_a_link_to_the_ticket(): void
    {
        $ticket = $this->ticket();

        $this->assignAsOwner($ticket);

        Mail::assertQueued(TicketAssignedMail::class, function (TicketAssignedMail $mail) use ($ticket) {
            $mail->assertSeeInHtml($this->workspace->owner->name.' assigned you a ticket');
            $mail->assertSeeInHtml('Checkout page is blank');
            $mail->assertSeeInHtml('https://app.helpnest.test/w/acme/tickets/'.$ticket->number);

            return $mail->hasTo('bilal@helpnest.test')
                && $mail->envelope()->subject === "[Acme Support] {$ticket->reference} assigned to you: Checkout page is blank";
        });
        Mail::assertNothingSent();
    }

    public function test_a_customer_reply_queues_an_email_quoting_it(): void
    {
        $ticket = $this->ticket(['assignee_id' => $this->agent->id]);

        app(TicketMessageService::class)->receiveFromCustomer($ticket, 'The page is still blank on Safari.');

        Mail::assertQueued(CustomerRepliedMail::class, function (CustomerRepliedMail $mail) {
            $mail->assertSeeInHtml('The page is still blank on Safari.');

            return $mail->hasTo('bilal@helpnest.test')
                && str_starts_with($mail->envelope()->subject, '[Acme Support] Usman Tariq replied on #');
        });
    }

    public function test_emails_are_on_by_default_and_can_be_turned_off_one_kind_at_a_time(): void
    {
        Sanctum::actingAs($this->agent);

        $defaults = $this->getJson('/api/v1/profile/notifications')->assertOk()->json();
        $this->assertSame(['label' => 'A ticket is assigned to me', 'email' => true], $defaults['ticket.assigned']);
        $this->assertTrue($defaults['ticket.customer_replied']['email']);

        $saved = $this->putJson('/api/v1/profile/notifications', ['preferences' => ['ticket.assigned' => ['email' => false]]])
            ->assertOk()
            ->json();
        $this->assertFalse($saved['ticket.assigned']['email']);
        $this->assertTrue($saved['ticket.customer_replied']['email']);

        $ticket = $this->ticket();
        $this->assignAsOwner($ticket);
        app(TicketMessageService::class)->receiveFromCustomer($ticket->fresh(), 'Any news?');

        Mail::assertNotQueued(TicketAssignedMail::class);
        Mail::assertQueued(CustomerRepliedMail::class);
        // The bell still shows both.
        $this->assertSame(2, $this->agent->notifications()->count());
    }

    public function test_preferences_are_validated(): void
    {
        Sanctum::actingAs($this->agent);

        $this->putJson('/api/v1/profile/notifications', ['preferences' => ['ticket.deleted' => ['email' => false]]])
            ->assertJsonValidationErrors(['preferences' => 'Unknown notification kind: ticket.deleted.']);
        $this->putJson('/api/v1/profile/notifications', ['preferences' => ['ticket.assigned' => ['email' => 'maybe']]])
            ->assertUnprocessable();
        $this->putJson('/api/v1/profile/notifications', [])->assertJsonValidationErrors(['preferences']);

        $this->assertNull($this->agent->fresh()->notification_preferences);
    }

    public function test_your_own_actions_send_no_email(): void
    {
        $ticket = $this->ticket();
        Sanctum::actingAs($this->agent);

        $this->putJson("/api/v1/workspaces/acme/tickets/{$ticket->number}/assignee", ['assignee_id' => $this->agent->id])
            ->assertOk();

        Mail::assertNothingQueued();
    }
}
