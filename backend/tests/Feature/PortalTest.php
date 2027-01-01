<?php

namespace Tests\Feature;

use App\Enums\TicketChannel;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('portal');
        $this->workspace = Workspace::factory()->create(['slug' => 'acme', 'name' => 'Acme Support']);
    }

    private function form(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Usman Tariq',
            'email' => 'Usman@Northwind.test',
            'subject' => 'Checkout page is blank',
            'message' => 'The checkout page shows nothing since this morning.',
        ], $overrides);
    }

    public function test_anyone_can_see_which_workspace_the_portal_belongs_to(): void
    {
        $this->getJson('/api/v1/portal/acme')
            ->assertOk()
            ->assertExactJson(['name' => 'Acme Support', 'slug' => 'acme', 'accepting_tickets' => true]);

        $this->getJson('/api/v1/portal/nope')->assertNotFound();
    }

    public function test_a_customer_can_open_a_ticket_without_an_account(): void
    {
        $this->postJson('/api/v1/portal/acme/tickets', $this->form())
            ->assertCreated()
            ->assertExactJson([
                'reference' => '#1',
                'message' => 'Thanks, we have your request. Your reference is #1.',
            ]);

        $ticket = Ticket::sole();
        $this->assertSame('Checkout page is blank', $ticket->subject);
        $this->assertSame(TicketChannel::Web, $ticket->channel);
        $this->assertNull($ticket->created_by);
        $this->assertSame('usman@northwind.test', $ticket->customer->email);
        $this->assertSame('The checkout page shows nothing since this morning.', $ticket->messages()->sole()->body);
        $this->assertNotNull($ticket->first_response_due_at);
    }

    public function test_the_form_is_validated(): void
    {
        $this->postJson('/api/v1/portal/acme/tickets', $this->form(['email' => 'nope', 'message' => 'Help', 'subject' => '']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'email',
                'subject',
                'message' => 'Tell us a little more, so we can help the first time.',
            ]);
    }

    public function test_a_filled_hidden_field_is_refused_as_a_bot(): void
    {
        $this->postJson('/api/v1/portal/acme/tickets', $this->form(['website' => 'https://spam.test']))
            ->assertJsonValidationErrors(['website' => 'This form could not be sent.']);

        $this->assertSame(0, Ticket::count());
    }

    public function test_a_workspace_can_close_its_portal(): void
    {
        Sanctum::actingAs($this->workspace->owner);
        $this->patchJson('/api/v1/workspaces/acme', ['portal_enabled' => false])
            ->assertOk()
            ->assertJsonPath('portal_enabled', false);

        $this->getJson('/api/v1/portal/acme')->assertJsonPath('accepting_tickets', false);
        $this->postJson('/api/v1/portal/acme/tickets', $this->form())
            ->assertForbidden()
            ->assertJsonPath('message', 'Acme Support is not taking requests through this form right now.');
    }

    public function test_agents_cannot_change_the_portal_setting(): void
    {
        $agent = User::factory()->create();
        $this->workspace->members()->attach($agent->id, ['role' => 'agent']);
        Sanctum::actingAs($agent);

        $this->patchJson('/api/v1/workspaces/acme', ['portal_enabled' => false])->assertForbidden();
    }

    public function test_one_address_can_only_send_a_few_tickets_a_minute(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/portal/acme/tickets', $this->form(['subject' => "Question {$i}"]))->assertCreated();
        }

        $this->postJson('/api/v1/portal/acme/tickets', $this->form())->assertTooManyRequests();
        $this->assertSame(5, Ticket::count());
    }

    public function test_the_portal_shows_nothing_about_the_team_or_other_tickets(): void
    {
        $this->postJson('/api/v1/portal/acme/tickets', $this->form())->assertCreated();

        $response = $this->getJson('/api/v1/portal/acme')->assertOk();

        $this->assertSame(['name', 'slug', 'accepting_tickets'], array_keys($response->json()));
    }
}
