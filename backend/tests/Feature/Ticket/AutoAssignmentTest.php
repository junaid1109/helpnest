<?php

namespace Tests\Feature\Ticket;

use App\Enums\TicketEvent;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AutoAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    /** @var list<User> */
    private array $agents;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        // Owners take part like anyone else, so step this one out to keep the turns simple.
        $this->workspace->members()->updateExistingPivot($this->workspace->owner_id, ['available' => false]);

        $this->agents = User::factory()->count(3)->create()->all();
        foreach ($this->agents as $agent) {
            $this->workspace->members()->attach($agent->id, ['role' => 'agent']);
        }
    }

    private function enable(): void
    {
        Sanctum::actingAs($this->workspace->owner);
        $this->putJson('/api/v1/workspaces/acme/auto-assignment', ['enabled' => true])
            ->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('available_members', 3);
    }

    private function open(array $extra = []): ?int
    {
        $number = $this->postJson('/api/v1/workspaces/acme/tickets', [
            'subject' => 'Checkout page is blank',
            'customer' => ['email' => 'usman@northwind.test'],
            ...$extra,
        ])->assertCreated()->json('number');

        return Ticket::where('number', $number)->value('assignee_id');
    }

    public function test_it_is_off_until_an_admin_turns_it_on(): void
    {
        Sanctum::actingAs($this->agents[0]);

        $this->getJson('/api/v1/workspaces/acme/auto-assignment')->assertOk()->assertJsonPath('enabled', false);
        $this->assertNull($this->open());

        $this->putJson('/api/v1/workspaces/acme/auto-assignment', ['enabled' => true])->assertForbidden();
    }

    public function test_new_tickets_go_to_each_available_member_in_turn(): void
    {
        $this->enable();

        $assignees = array_map(fn () => $this->open(), range(1, 4));

        $ids = array_map(fn (User $agent) => $agent->id, $this->agents);
        $this->assertSame([...$ids, $ids[0]], $assignees);
    }

    public function test_members_who_step_out_are_skipped_until_they_step_back_in(): void
    {
        $this->enable();
        [$first, $second, $third] = $this->agents;

        Sanctum::actingAs($second);
        $this->putJson('/api/v1/workspaces/acme/availability', ['available' => false])
            ->assertOk()
            ->assertJsonPath('available_member_ids', [$first->id, $third->id]);

        $this->assertSame([$first->id, $third->id, $first->id], [$this->open(), $this->open(), $this->open()]);

        $this->putJson('/api/v1/workspaces/acme/availability', ['available' => true])->assertOk();
        $this->assertSame($second->id, $this->open());

        $members = collect($this->getJson('/api/v1/workspaces/acme/members')->assertOk()->json());
        $this->assertTrue($members->firstWhere('id', $second->id)['available']);
        $this->assertFalse($members->firstWhere('id', $this->workspace->owner_id)['available']);
    }

    public function test_a_chosen_assignee_is_kept_and_does_not_take_a_turn(): void
    {
        $this->enable();
        [$first, $second] = $this->agents;

        $this->assertSame($second->id, $this->open(['assignee_id' => $second->id]));
        $this->assertSame($first->id, $this->open());
    }

    public function test_tickets_stay_unassigned_when_nobody_is_available(): void
    {
        $this->enable();
        foreach ($this->agents as $agent) {
            $this->workspace->members()->updateExistingPivot($agent->id, ['available' => false]);
        }

        $this->assertNull($this->open());
    }

    public function test_the_history_shows_the_assignment_was_automatic(): void
    {
        $this->enable();

        $this->open();

        $assigned = TicketActivity::where('event', TicketEvent::Assigned)->sole();
        $this->assertNull($assigned->user_id);
        $this->assertSame($this->agents[0]->name, $assigned->changes['assignee']['to']);
    }

    public function test_settings_are_validated(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->putJson('/api/v1/workspaces/acme/auto-assignment', ['enabled' => 'sometimes'])
            ->assertJsonValidationErrors(['enabled']);
        $this->putJson('/api/v1/workspaces/acme/availability', [])->assertJsonValidationErrors(['available']);
    }

    public function test_each_workspace_keeps_its_own_turns(): void
    {
        $this->enable();
        $this->open();

        $other = Workspace::factory()->create(['slug' => 'globex', 'auto_assign' => true]);
        $other->members()->attach($this->agents[0]->id, ['role' => 'agent']);
        $other->members()->updateExistingPivot($other->owner_id, ['available' => false]);

        Sanctum::actingAs($this->agents[0]);
        $number = $this->postJson('/api/v1/workspaces/globex/tickets', [
            'subject' => 'Hello',
            'customer' => ['email' => 'someone@globex.test'],
        ])->assertCreated()->json('number');

        $this->assertSame($this->agents[0]->id, $other->tickets()->where('number', $number)->value('assignee_id'));
        $this->assertSame($this->agents[1]->id, $this->open());
    }
}
