<?php

namespace Tests\Feature;

use App\Enums\TicketChannel;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InboundEmailTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-inbound-secret';

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'helpnest.inbound_email.secret' => self::SECRET,
            'helpnest.inbound_email.domain' => 'inbound.helpnest.test',
        ]);
        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
    }

    private function email(array $overrides = []): array
    {
        return array_replace([
            'to' => ['acme@inbound.helpnest.test'],
            'from' => ['email' => 'Usman@Northwind.test', 'name' => 'Usman Tariq'],
            'subject' => 'Checkout page is blank',
            'text' => "The checkout page shows nothing since this morning.\n--\nUsman",
            'message_id' => '<abc-1@mail.northwind.test>',
        ], $overrides);
    }

    private function deliver(array $email, ?string $secret = self::SECRET): TestResponse
    {
        $body = json_encode($email);

        return $this->call('POST', '/api/v1/inbound/email', [], [], [], array_filter([
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HELPNEST_SIGNATURE' => $secret === null ? null : hash_hmac('sha256', $body, $secret),
        ]), $body);
    }

    public function test_a_new_email_opens_a_ticket_for_the_customer(): void
    {
        $this->deliver($this->email())
            ->assertStatus(202)
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('ticket.reference', '#1');

        $ticket = Ticket::sole();
        $this->assertSame('Checkout page is blank', $ticket->subject);
        $this->assertSame(TicketChannel::Email, $ticket->channel);
        $this->assertNull($ticket->created_by);
        $this->assertNotNull($ticket->first_response_due_at);
        $this->assertSame('usman@northwind.test', $ticket->customer->email);
        $this->assertSame('Usman Tariq', $ticket->customer->name);

        $message = $ticket->messages()->sole();
        $this->assertSame($ticket->customer_id, $message->customer_id);
        $this->assertSame('The checkout page shows nothing since this morning.', $message->body);
        $this->assertSame('abc-1@mail.northwind.test', $message->email_message_id);
    }

    public function test_a_reply_is_added_to_the_ticket_it_answers_and_reopens_it(): void
    {
        $this->deliver($this->email());
        $ticket = Ticket::sole();
        $ticket->forceFill(['status' => TicketStatus::Pending])->save();

        $this->deliver($this->email([
            'subject' => 'Re: Checkout page is blank',
            'text' => "Here is a screenshot.\n\nOn Fri, 1 Jan 2027, Acme wrote:\n> Can you send a screenshot?",
            'message_id' => '<abc-2@mail.northwind.test>',
            'in_reply_to' => '<agent-reply@helpnest.test>',
            'references' => ['<abc-1@mail.northwind.test>', '<agent-reply@helpnest.test>'],
        ]))->assertStatus(202)->assertJsonPath('status', 'replied')->assertJsonPath('ticket.reference', '#1');

        $this->assertSame(1, Ticket::count());
        $this->assertSame(['The checkout page shows nothing since this morning.', 'Here is a screenshot.'], $ticket->messages()->oldest('id')->pluck('body')->all());
        $this->assertSame(TicketStatus::Open, $ticket->fresh()->status);
    }

    public function test_the_ticket_reference_in_the_subject_also_threads_a_reply(): void
    {
        $this->deliver($this->email());

        $this->deliver($this->email([
            'subject' => 'Re: [#1] Checkout page is blank',
            'text' => 'Any update?',
            'message_id' => '<abc-3@mail.northwind.test>',
        ]))->assertJsonPath('status', 'replied');

        $this->assertSame(2, Ticket::sole()->messages()->count());
    }

    public function test_someone_else_cannot_write_into_a_customers_ticket(): void
    {
        $this->deliver($this->email());

        $this->deliver($this->email([
            'from' => ['email' => 'stranger@example.test'],
            'subject' => 'Re: [#1] Checkout page is blank',
            'message_id' => '<other@example.test>',
        ]))->assertJsonPath('status', 'created')->assertJsonPath('ticket.reference', '#2');

        $this->assertSame('Checkout page is blank', Ticket::where('number', 2)->value('subject'));
    }

    public function test_a_reply_to_a_closed_ticket_starts_a_new_one(): void
    {
        $this->deliver($this->email());
        Ticket::sole()->forceFill(['status' => TicketStatus::Closed])->save();

        $this->deliver($this->email([
            'subject' => 'Re: Checkout page is blank',
            'message_id' => '<abc-4@mail.northwind.test>',
            'in_reply_to' => '<abc-1@mail.northwind.test>',
        ]))->assertJsonPath('status', 'created');

        $this->assertSame('Checkout page is blank', Ticket::where('number', 2)->value('subject'));
    }

    public function test_the_same_email_delivered_twice_is_only_kept_once(): void
    {
        $this->deliver($this->email())->assertJsonPath('status', 'created');
        $this->deliver($this->email())->assertStatus(202)->assertJsonPath('status', 'duplicate')->assertJsonPath('ticket.reference', '#1');

        $this->assertSame(1, TicketMessage::count());
    }

    public function test_plus_addressing_and_other_recipients_are_understood(): void
    {
        $this->deliver($this->email([
            'to' => ['someone@elsewhere.test', 'Support+acme@Inbound.HelpNest.test'],
            'subject' => 'Fwd: RE: Invoice missing',
        ]))->assertJsonPath('status', 'created');

        $this->assertSame('Invoice missing', Ticket::sole()->subject);
    }

    public function test_an_unknown_address_is_accepted_but_ignored(): void
    {
        $this->deliver($this->email(['to' => ['nobody@inbound.helpnest.test']]))
            ->assertStatus(202)
            ->assertJsonPath('status', 'ignored')
            ->assertJsonPath('reason', 'No workspace uses this address.');

        $this->assertSame(0, Ticket::count());
    }

    public function test_an_email_with_no_subject_still_gets_one(): void
    {
        $this->deliver($this->email(['subject' => null]))->assertJsonPath('status', 'created');

        $this->assertSame('(no subject)', Ticket::sole()->subject);
    }

    public function test_the_webhook_needs_a_valid_signature(): void
    {
        $this->deliver($this->email(), secret: null)->assertUnauthorized();
        $this->deliver($this->email(), secret: 'wrong')->assertUnauthorized()->assertJsonPath('message', 'The signature does not match.');

        config(['helpnest.inbound_email.secret' => null]);
        $this->deliver($this->email())->assertStatus(503);

        $this->assertSame(0, Ticket::count());
    }

    public function test_the_payload_is_validated(): void
    {
        $this->deliver(['to' => [], 'from' => ['email' => 'not-an-email']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to', 'from.email', 'text']);
    }

    public function test_an_assigned_agent_is_notified_of_an_emailed_reply(): void
    {
        $this->deliver($this->email());
        $agent = User::factory()->create();
        $this->workspace->members()->attach($agent->id, ['role' => 'agent']);
        Ticket::sole()->forceFill(['assignee_id' => $agent->id])->save();

        $this->deliver($this->email(['message_id' => '<abc-5@x>', 'in_reply_to' => '<abc-1@mail.northwind.test>', 'text' => 'Bump']));

        $this->assertSame('ticket.customer_replied', $agent->notifications()->sole()->type);
    }

    public function test_the_workspace_shows_its_inbound_address(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->getJson('/api/v1/workspaces/acme')->assertJsonPath('inbound_email', 'acme@inbound.helpnest.test');
        $this->assertSame(0, Customer::count());
    }
}
