<?php

namespace Tests\Feature\Ticket;

use App\Enums\MessageType;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Models\Workspace;
use App\Services\TicketMessageService;
use App\Services\TicketSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketSearchTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    private Ticket $checkout;

    private Ticket $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $this->agent = User::factory()->create();
        $this->workspace->members()->attach($this->agent->id, ['role' => 'agent']);

        $usman = Customer::factory()->for($this->workspace)->create(['name' => 'Usman Tariq', 'email' => 'usman@northwind.test', 'company' => null]);
        $emma = Customer::factory()->for($this->workspace)->create(['name' => 'Emma Clarke', 'email' => 'emma@brightlane.test', 'company' => null]);

        $this->checkout = Ticket::factory()->forCustomer($usman)->create(['subject' => 'Checkout page is blank']);
        $this->invoice = Ticket::factory()->forCustomer($emma)->create(['subject' => 'Question about my invoice']);

        $messages = app(TicketMessageService::class);
        $messages->receiveFromCustomer($this->checkout, 'It happens on Safari after I add a coupon code.');
        $messages->postFromAgent($this->invoice, $this->agent, MessageType::Note, 'Customer was charged VAT twice in November.');

        Sanctum::actingAs($this->agent);
    }

    /**
     * @return list<int>
     */
    private function search(string $q): array
    {
        return collect($this->getJson('/api/v1/workspaces/acme/tickets?view=all&q='.urlencode($q))->assertOk()->json('data'))
            ->pluck('id')
            ->sort()
            ->values()
            ->all();
    }

    public function test_it_finds_words_in_messages_not_just_the_subject(): void
    {
        $this->assertSame([$this->checkout->id], $this->search('coupon'));
        $this->assertSame([$this->checkout->id], $this->search('SAFARI'));
    }

    public function test_internal_notes_are_searchable_for_the_team(): void
    {
        $this->assertSame([$this->invoice->id], $this->search('vat twice'));
    }

    public function test_every_word_has_to_match(): void
    {
        $this->assertSame([$this->checkout->id], $this->search('safari coupon'));
        $this->assertSame([], $this->search('safari invoice'));
    }

    public function test_it_finds_tickets_by_customer_name_or_email(): void
    {
        $this->assertSame([$this->invoice->id], $this->search('emma'));
        $this->assertSame([$this->checkout->id], $this->search('northwind'));
    }

    public function test_a_number_finds_the_ticket_with_that_number(): void
    {
        $this->assertSame([$this->invoice->id], $this->search('#'.$this->invoice->number));
    }

    public function test_new_messages_and_edits_are_found_straight_away(): void
    {
        TicketMessage::factory()->for($this->invoice)->create(['body' => 'Refund issued through Stripe.']);
        $this->assertSame([$this->invoice->id], $this->search('stripe'));

        $this->checkout->update(['subject' => 'Payment form frozen']);
        $this->assertSame([$this->checkout->id], $this->search('frozen'));
        $this->assertSame([], $this->search('blank'));
    }

    public function test_renaming_a_customer_updates_their_tickets(): void
    {
        $this->checkout->customer->update(['name' => 'Usman Qureshi']);

        $this->assertSame([$this->checkout->id], $this->search('qureshi'));
    }

    public function test_deleting_a_message_removes_its_words(): void
    {
        $message = TicketMessage::factory()->for($this->invoice)->create(['body' => 'Temporary workaround']);
        $message->delete();

        $this->assertSame([], $this->search('workaround'));
    }

    public function test_like_wildcards_in_a_query_are_matched_literally(): void
    {
        $this->assertSame([], $this->search('100%'));
        $this->assertSame([], $this->search('_'));
    }

    public function test_search_stays_inside_the_workspace(): void
    {
        Ticket::factory()->create(['subject' => 'Coupon not applied']);

        $this->assertSame([$this->checkout->id], $this->search('coupon'));
    }

    public function test_query_words_are_normalised(): void
    {
        $this->assertSame(['refund', 'stripe', 'nov'], TicketSearch::words('  Refund, STRIPE!! refund nov '));
    }
}
