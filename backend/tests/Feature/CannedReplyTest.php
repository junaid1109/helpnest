<?php

namespace Tests\Feature;

use App\Models\CannedReply;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CannedReplyRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CannedReplyTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme', 'name' => 'Acme Support']);
        $this->agent = User::factory()->create(['name' => 'Hina Malik']);
        $this->workspace->members()->attach($this->agent->id, ['role' => 'agent']);

        Sanctum::actingAs($this->agent);
    }

    public function test_a_member_can_save_a_canned_reply_with_placeholders(): void
    {
        $this->postJson('/api/v1/workspaces/acme/canned-replies', [
            'title' => 'Refund on the way',
            'shortcut' => '/Refund',
            'body' => "Hi {{customer.first_name}}, your refund for {{ ticket.reference }} is on its way.\n{{agent.first_name}}",
        ])
            ->assertCreated()
            ->assertJsonPath('shortcut', 'refund')
            ->assertJsonPath('created_by.name', 'Hina Malik')
            ->assertJsonPath('times_used', 0);
    }

    public function test_unknown_placeholders_are_caught_when_saving(): void
    {
        $this->postJson('/api/v1/workspaces/acme/canned-replies', [
            'title' => 'Typo',
            'body' => 'Hi {{customer.firstname}} from {{company.name}}',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.body.0', 'Unknown placeholder: {{customer.firstname}}, {{company.name}}.');
    }

    public function test_shortcuts_are_unique_in_a_workspace(): void
    {
        CannedReply::factory()->for($this->workspace)->create(['shortcut' => 'refund']);
        CannedReply::factory()->create(['shortcut' => 'hello']);

        $this->postJson('/api/v1/workspaces/acme/canned-replies', ['title' => 'x', 'body' => 'y', 'shortcut' => 'refund'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.shortcut.0', 'Another canned reply already uses this shortcut.');

        $this->postJson('/api/v1/workspaces/acme/canned-replies', ['title' => 'x', 'body' => 'y', 'shortcut' => 'hello'])
            ->assertCreated();
    }

    public function test_the_list_puts_the_most_used_first_and_can_be_searched(): void
    {
        CannedReply::factory()->for($this->workspace)->create(['title' => 'Password reset', 'shortcut' => 'reset']);
        $popular = CannedReply::factory()->for($this->workspace)->create(['title' => 'Refund on the way', 'shortcut' => 'refund']);
        $popular->forceFill(['times_used' => 12])->save();
        CannedReply::factory()->create(['title' => 'Refund elsewhere']);

        $this->getJson('/api/v1/workspaces/acme/canned-replies')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.title', 'Refund on the way');

        $this->getJson('/api/v1/workspaces/acme/canned-replies?q=PASSWORD')->assertJsonCount(1)->assertJsonPath('0.shortcut', 'reset');
        $this->getJson('/api/v1/workspaces/acme/canned-replies?q=/ref')->assertJsonCount(1)->assertJsonPath('0.shortcut', 'refund');
        $this->getJson('/api/v1/workspaces/acme/canned-replies?q=%25')->assertJsonCount(0);
    }

    public function test_rendering_fills_the_placeholders_for_a_ticket_and_counts_the_use(): void
    {
        $customer = Customer::factory()->for($this->workspace)->create(['name' => 'Usman Tariq', 'email' => 'usman@northwind.test', 'company' => 'Northwind']);
        $ticket = Ticket::factory()->forCustomer($customer)->create(['subject' => 'Refund please']);
        $reply = CannedReply::factory()->for($this->workspace)->create([
            'body' => "Hi {{customer.first_name}} ({{customer.email}}, {{customer.company}}),\n"
                ."About {{ticket.reference}} \"{{ticket.subject}}\": done.\n{{agent.first_name}}, {{workspace.name}}",
        ]);

        $this->postJson("/api/v1/workspaces/acme/canned-replies/{$reply->id}/render", ['ticket' => $ticket->number])
            ->assertOk()
            ->assertJsonPath('body', "Hi Usman (usman@northwind.test, Northwind),\nAbout #1 \"Refund please\": done.\nHina, Acme Support");

        $this->assertSame(1, $reply->fresh()->times_used);
    }

    public function test_rendering_needs_a_ticket_from_this_workspace(): void
    {
        $reply = CannedReply::factory()->for($this->workspace)->create();
        $foreign = Ticket::factory()->create(['number' => 5]);

        $this->postJson("/api/v1/workspaces/acme/canned-replies/{$reply->id}/render", ['ticket' => $foreign->number])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ticket');
    }

    public function test_only_the_author_or_an_admin_can_change_or_delete(): void
    {
        $colleague = User::factory()->create();
        $this->workspace->members()->attach($colleague->id, ['role' => 'agent']);
        $theirs = CannedReply::factory()->for($this->workspace)->create(['created_by' => $colleague->id]);
        $mine = CannedReply::factory()->for($this->workspace)->create(['created_by' => $this->agent->id]);

        $this->patchJson("/api/v1/workspaces/acme/canned-replies/{$theirs->id}", ['title' => 'Mine now'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Only the person who wrote this reply, or an owner or admin, can change it.');
        $this->deleteJson("/api/v1/workspaces/acme/canned-replies/{$theirs->id}")->assertForbidden();

        $this->patchJson("/api/v1/workspaces/acme/canned-replies/{$mine->id}", ['title' => 'Updated'])
            ->assertOk()
            ->assertJsonPath('title', 'Updated');

        Sanctum::actingAs($this->workspace->owner);
        $this->deleteJson("/api/v1/workspaces/acme/canned-replies/{$theirs->id}")->assertNoContent();
    }

    public function test_replies_from_another_workspace_are_not_found(): void
    {
        $foreign = CannedReply::factory()->create();

        $this->patchJson("/api/v1/workspaces/acme/canned-replies/{$foreign->id}", ['title' => 'x'])->assertNotFound();
        $this->postJson("/api/v1/workspaces/acme/canned-replies/{$foreign->id}/render", ['ticket' => 1])->assertNotFound();
    }

    public function test_the_placeholder_list_is_available(): void
    {
        $this->getJson('/api/v1/workspaces/acme/canned-replies/placeholders')
            ->assertOk()
            ->assertJsonCount(count(CannedReplyRenderer::PLACEHOLDERS))
            ->assertJsonPath('0', ['placeholder' => '{{customer.name}}', 'label' => "Customer's full name"]);
    }

    public function test_non_members_get_a_not_found(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/workspaces/acme/canned-replies')->assertNotFound();
        $this->postJson('/api/v1/workspaces/acme/canned-replies', ['title' => 'x', 'body' => 'y'])->assertNotFound();
    }
}
