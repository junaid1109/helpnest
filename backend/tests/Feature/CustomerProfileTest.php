<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerProfileTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private Customer $usman;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $agent = User::factory()->create();
        $this->workspace->members()->attach($agent->id, ['role' => 'agent']);
        $this->usman = Customer::factory()->for($this->workspace)->create([
            'name' => 'Usman Tariq',
            'email' => 'usman@northwind.test',
            'company' => 'Northwind',
            'last_contacted_at' => now()->subHour(),
        ]);

        Sanctum::actingAs($agent);
    }

    public function test_a_profile_shows_details_and_ticket_counts(): void
    {
        Ticket::factory()->forCustomer($this->usman)->count(2)->create();
        Ticket::factory()->forCustomer($this->usman)->status(TicketStatus::Solved)->create();

        $this->getJson("/api/v1/workspaces/acme/customers/{$this->usman->id}")
            ->assertOk()
            ->assertJsonPath('name', 'Usman Tariq')
            ->assertJsonPath('company', 'Northwind')
            ->assertJsonPath('tickets_count', 3)
            ->assertJsonPath('open_tickets_count', 2);
    }

    public function test_the_list_shows_recent_contacts_first_and_can_be_searched(): void
    {
        Customer::factory()->for($this->workspace)->create(['name' => 'Emma Clarke', 'last_contacted_at' => now()]);
        Customer::factory()->for($this->workspace)->create(['name' => 'Never Wrote', 'last_contacted_at' => null]);
        Customer::factory()->create(['name' => 'Elsewhere Person']);

        $this->getJson('/api/v1/workspaces/acme/customers')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.*.name', ['Emma Clarke', 'Usman Tariq', 'Never Wrote']);

        $this->getJson('/api/v1/workspaces/acme/customers?q=northwind')
            ->assertJsonPath('data.*.name', ['Usman Tariq']);
    }

    public function test_details_can_be_corrected(): void
    {
        $this->patchJson("/api/v1/workspaces/acme/customers/{$this->usman->id}", [
            'name' => 'Usman Qureshi',
            'phone' => '+92 300 1234567',
            'timezone' => 'Asia/Karachi',
            'email' => ' Usman.Q@Northwind.test ',
        ])
            ->assertOk()
            ->assertJsonPath('name', 'Usman Qureshi')
            ->assertJsonPath('phone', '+92 300 1234567')
            ->assertJsonPath('timezone', 'Asia/Karachi')
            ->assertJsonPath('email', 'usman.q@northwind.test');
    }

    public function test_updates_are_validated(): void
    {
        Customer::factory()->for($this->workspace)->create(['email' => 'taken@example.test']);

        $this->patchJson("/api/v1/workspaces/acme/customers/{$this->usman->id}", [
            'email' => 'TAKEN@example.test',
            'phone' => 'call me maybe',
            'timezone' => 'Mars/Olympus',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Another customer in this workspace already uses this email.')
            ->assertJsonValidationErrors(['phone', 'timezone']);
    }

    public function test_customers_of_another_workspace_are_not_found(): void
    {
        $foreign = Customer::factory()->create();

        $this->getJson("/api/v1/workspaces/acme/customers/{$foreign->id}")->assertNotFound();
        $this->patchJson("/api/v1/workspaces/acme/customers/{$foreign->id}", ['name' => 'x'])->assertNotFound();
    }

    public function test_non_members_get_a_not_found(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/workspaces/acme/customers')->assertNotFound();
        $this->getJson("/api/v1/workspaces/acme/customers/{$this->usman->id}")->assertNotFound();
    }
}
