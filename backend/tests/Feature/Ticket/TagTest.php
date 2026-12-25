<?php

namespace Tests\Feature\Ticket;

use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TagTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $this->agent = User::factory()->create(['name' => 'Hina']);
        $this->workspace->members()->attach($this->agent->id, ['role' => 'agent']);

        Sanctum::actingAs($this->agent);
    }

    public function test_members_can_create_and_list_tags(): void
    {
        $this->postJson('/api/v1/workspaces/acme/tags', ['name' => '  Billing  Issue ', 'color' => 'amber'])
            ->assertCreated()
            ->assertJsonPath('name', 'billing issue')
            ->assertJsonPath('color', 'amber');

        $tag = Tag::sole();
        foreach (Ticket::factory()->for($this->workspace)->count(3)->create() as $ticket) {
            $ticket->tags()->attach($tag);
        }

        $this->getJson('/api/v1/workspaces/acme/tags')
            ->assertOk()
            ->assertJsonPath('0.name', 'billing issue')
            ->assertJsonPath('0.tickets_count', 3);
    }

    public function test_tag_names_are_unique_per_workspace_regardless_of_case(): void
    {
        Tag::factory()->for($this->workspace)->create(['name' => 'bug']);
        Tag::factory()->create(['name' => 'refund']);

        $this->postJson('/api/v1/workspaces/acme/tags', ['name' => 'BUG'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'This workspace already has a tag with that name.');

        $this->postJson('/api/v1/workspaces/acme/tags', ['name' => 'refund'])->assertCreated();
    }

    public function test_tag_input_is_validated(): void
    {
        $this->postJson('/api/v1/workspaces/acme/tags', ['name' => '<script>', 'color' => 'neon'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'color']);
    }

    public function test_only_owners_and_admins_can_rename_or_delete_tags(): void
    {
        $tag = Tag::factory()->for($this->workspace)->create(['name' => 'bug']);

        $this->patchJson("/api/v1/workspaces/acme/tags/{$tag->id}", ['name' => 'defect'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Only owners and admins can rename or delete tags.');
        $this->deleteJson("/api/v1/workspaces/acme/tags/{$tag->id}")->assertForbidden();

        Sanctum::actingAs($this->workspace->owner);

        $this->patchJson("/api/v1/workspaces/acme/tags/{$tag->id}", ['name' => 'Defect', 'color' => 'red'])
            ->assertOk()
            ->assertJsonPath('name', 'defect')
            ->assertJsonPath('color', 'red');

        $this->deleteJson("/api/v1/workspaces/acme/tags/{$tag->id}")->assertNoContent();
        $this->assertSame(0, Tag::count());
    }

    public function test_a_tag_from_another_workspace_is_not_found(): void
    {
        $foreign = Tag::factory()->create();
        Sanctum::actingAs($this->workspace->owner);

        $this->patchJson("/api/v1/workspaces/acme/tags/{$foreign->id}", ['name' => 'mine'])->assertNotFound();
        $this->deleteJson("/api/v1/workspaces/acme/tags/{$foreign->id}")->assertNotFound();
    }

    public function test_tagging_a_ticket_sets_exactly_the_given_tags_and_creates_new_ones(): void
    {
        $ticket = Ticket::factory()->for($this->workspace)->create();
        Tag::factory()->for($this->workspace)->create(['name' => 'bug']);
        $url = "/api/v1/workspaces/acme/tickets/{$ticket->number}/tags";

        $this->putJson($url, ['tags' => ['Bug', 'safari', 'bug ']])
            ->assertOk()
            ->assertJsonCount(2, 'tags')
            ->assertJsonPath('tags.*.name', ['bug', 'safari']);

        $this->assertSame(2, Tag::count());

        $this->putJson($url, ['tags' => ['safari']])->assertOk()->assertJsonPath('tags.*.name', ['safari']);
        $this->putJson($url, ['tags' => []])->assertOk()->assertJsonCount(0, 'tags');
    }

    public function test_tag_changes_appear_in_the_ticket_history(): void
    {
        $ticket = Ticket::factory()->for($this->workspace)->create();
        $url = "/api/v1/workspaces/acme/tickets/{$ticket->number}";

        $this->putJson("{$url}/tags", ['tags' => ['vip', 'billing']])->assertOk();
        $this->putJson("{$url}/tags", ['tags' => ['billing', 'vip']])->assertOk();
        $this->putJson("{$url}/tags", ['tags' => []])->assertOk();

        $this->getJson("{$url}/activity")
            ->assertJsonCount(2)
            ->assertJsonPath('0.summary', 'Hina changed the tags to billing, vip')
            ->assertJsonPath('1.summary', 'Hina changed the tags to none');
    }

    public function test_a_ticket_takes_at_most_ten_tags(): void
    {
        $ticket = Ticket::factory()->for($this->workspace)->create();

        $this->putJson("/api/v1/workspaces/acme/tickets/{$ticket->number}/tags", ['tags' => array_map(fn ($i) => "t{$i}", range(1, 11))])
            ->assertUnprocessable()
            ->assertJsonPath('errors.tags.0', 'A ticket can have at most 10 tags.');
    }

    public function test_the_ticket_list_filters_by_tag_and_shows_tags(): void
    {
        $vip = Tag::factory()->for($this->workspace)->create(['name' => 'vip']);
        $tagged = Ticket::factory()->for($this->workspace)->create();
        $tagged->tags()->attach($vip);
        Ticket::factory()->for($this->workspace)->create();

        $this->getJson('/api/v1/workspaces/acme/tickets?tag=VIP')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $tagged->id)
            ->assertJsonPath('data.0.tags.0.name', 'vip');
    }

    public function test_non_members_cannot_see_tags(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/workspaces/acme/tags')->assertNotFound();
        $this->postJson('/api/v1/workspaces/acme/tags', ['name' => 'x'])->assertNotFound();
    }
}
