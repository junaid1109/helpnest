<?php

namespace Tests\Feature\Ticket;

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\Workspace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class CustomerModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_is_stored_trimmed_and_lowercase(): void
    {
        $customer = Customer::factory()->create(['email' => '  Usman@Northwind.TEST ']);

        $this->assertSame('usman@northwind.test', $customer->fresh()->email);
    }

    public function test_email_is_unique_within_a_workspace(): void
    {
        $customer = Customer::factory()->create(['email' => 'usman@northwind.test']);

        $this->expectException(UniqueConstraintViolationException::class);

        Customer::factory()->for($customer->workspace)->create(['email' => 'USMAN@northwind.test']);
    }

    public function test_the_same_email_can_be_a_customer_of_two_workspaces(): void
    {
        [$acme, $globex] = Workspace::factory()->count(2)->create();

        Customer::factory()->for($acme)->create(['email' => 'usman@northwind.test']);
        Customer::factory()->for($globex)->create(['email' => 'usman@northwind.test']);

        $this->assertSame(2, Customer::where('email', 'usman@northwind.test')->count());
    }

    public function test_find_or_create_reuses_an_existing_customer(): void
    {
        $workspace = Workspace::factory()->create();
        $existing = Customer::factory()->for($workspace)->create(['email' => 'emma@brightlane.test', 'name' => 'Emma Clarke']);

        $found = Customer::findOrCreateForWorkspace($workspace, 'Emma@Brightlane.test', ['name' => 'Someone Else']);

        $this->assertTrue($found->is($existing));
        $this->assertSame('Emma Clarke', $found->name);
        $this->assertSame(1, $workspace->customers()->count());
    }

    public function test_find_or_create_guesses_a_name_from_the_email(): void
    {
        $customer = Customer::findOrCreateForWorkspace(Workspace::factory()->create(), 'farah.khan_99@mail.test');

        $this->assertSame('Farah Khan 99', $customer->name);
        $this->assertTrue($customer->wasRecentlyCreated);
    }

    public function test_search_matches_name_email_or_company_case_insensitively(): void
    {
        $workspace = Workspace::factory()->create();
        $usman = Customer::factory()->for($workspace)->create(['name' => 'Usman Tariq', 'email' => 'u@one.test', 'company' => 'Northwind']);
        $emma = Customer::factory()->for($workspace)->create(['name' => 'Emma Clarke', 'email' => 'emma@brightlane.test', 'company' => null]);

        $this->assertSame([$usman->id], $workspace->customers()->search('usMAN')->pluck('id')->all());
        $this->assertSame([$emma->id], $workspace->customers()->search('brightlane')->pluck('id')->all());
        $this->assertSame([$usman->id], $workspace->customers()->search('north')->pluck('id')->all());
        $this->assertCount(2, $workspace->customers()->search('  ')->get());
        $this->assertCount(0, $workspace->customers()->search('100%')->get());
    }

    public function test_tickets_belong_to_a_customer(): void
    {
        $customer = Customer::factory()->create();
        $ticket = Ticket::factory()->forCustomer($customer)->create();

        $this->assertTrue($ticket->customer->is($customer));
        $this->assertSame([$ticket->id], $customer->tickets()->pluck('id')->all());
    }

    public function test_a_ticket_cannot_point_at_another_workspaces_customer(): void
    {
        $customer = Customer::factory()->create();
        $ticket = Ticket::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        $ticket->update(['customer_id' => $customer->id]);
    }

    public function test_deleting_a_customer_keeps_their_tickets(): void
    {
        $customer = Customer::factory()->create();
        $ticket = Ticket::factory()->forCustomer($customer)->create();

        $customer->delete();

        $this->assertNull($ticket->fresh()->customer_id);
    }
}
