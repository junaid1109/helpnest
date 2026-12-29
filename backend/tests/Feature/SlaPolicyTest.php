<?php

namespace Tests\Feature;

use App\Enums\TicketPriority;
use App\Models\SlaPolicy;
use App\Models\User;
use App\Models\Workspace;
use App\Services\SlaPolicies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SlaPolicyTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $this->agent = User::factory()->create();
        $this->workspace->members()->attach($this->agent->id, ['role' => 'agent']);
    }

    private function save(array $policies)
    {
        return $this->putJson('/api/v1/workspaces/acme/sla-policies', ['policies' => $policies]);
    }

    public function test_a_new_workspace_gets_default_targets_for_every_priority(): void
    {
        Sanctum::actingAs($this->agent);

        $this->getJson('/api/v1/workspaces/acme/sla-policies')
            ->assertOk()
            ->assertJsonCount(4)
            ->assertJsonPath('*.priority', ['urgent', 'high', 'normal', 'low'])
            ->assertJsonPath('0', [
                'priority' => 'urgent',
                'first_response_minutes' => 60,
                'resolution_minutes' => 240,
                'is_default' => true,
            ]);
    }

    public function test_an_admin_can_set_targets_for_some_priorities(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->save([
            ['priority' => 'urgent', 'first_response_minutes' => 30, 'resolution_minutes' => 120],
            ['priority' => 'low', 'first_response_minutes' => null, 'resolution_minutes' => null],
        ])
            ->assertOk()
            ->assertJsonPath('0.first_response_minutes', 30)
            ->assertJsonPath('0.is_default', false)
            ->assertJsonPath('1.is_default', true)
            ->assertJsonPath('3', ['priority' => 'low', 'first_response_minutes' => null, 'resolution_minutes' => null, 'is_default' => false]);

        $this->save([['priority' => 'urgent', 'first_response_minutes' => 15, 'resolution_minutes' => 60]])->assertOk();
        $this->assertSame(2, SlaPolicy::count());
    }

    public function test_targets_are_validated(): void
    {
        Sanctum::actingAs($this->workspace->owner);

        $this->save([
            ['priority' => 'urgent', 'first_response_minutes' => 120, 'resolution_minutes' => 60],
            ['priority' => 'high', 'first_response_minutes' => 0, 'resolution_minutes' => SlaPolicy::MAX_MINUTES + 1],
            ['priority' => 'critical', 'first_response_minutes' => 10, 'resolution_minutes' => 20],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'policies.0.resolution_minutes' => 'The resolution target cannot be shorter than the first response target.',
                'policies.1.resolution_minutes' => 'Targets can be at most 90 days.',
            ])
            ->assertJsonValidationErrors(['policies.1.first_response_minutes', 'policies.2.priority']);

        $this->save([
            ['priority' => 'low', 'first_response_minutes' => 10, 'resolution_minutes' => 20],
            ['priority' => 'low', 'first_response_minutes' => 10, 'resolution_minutes' => 20],
        ])->assertJsonValidationErrors(['policies.1.priority' => 'Each priority can appear only once.']);

        $this->assertSame(0, SlaPolicy::count());
    }

    public function test_agents_can_read_but_not_change_targets(): void
    {
        Sanctum::actingAs($this->agent);

        $this->save([['priority' => 'urgent', 'first_response_minutes' => 5, 'resolution_minutes' => 10]])
            ->assertForbidden()
            ->assertJsonPath('message', 'Only owners and admins can manage this workspace.');
        $this->deleteJson('/api/v1/workspaces/acme/sla-policies')->assertForbidden();
    }

    public function test_targets_can_be_reset_to_the_defaults(): void
    {
        Sanctum::actingAs($this->workspace->owner);
        $this->save([['priority' => 'normal', 'first_response_minutes' => 5, 'resolution_minutes' => 10]]);

        $this->deleteJson('/api/v1/workspaces/acme/sla-policies')
            ->assertOk()
            ->assertJsonPath('2.first_response_minutes', 480)
            ->assertJsonPath('2.is_default', true);
    }

    public function test_each_workspace_has_its_own_targets(): void
    {
        $other = Workspace::factory()->create();
        SlaPolicy::create(['workspace_id' => $other->id, 'priority' => 'high', 'first_response_minutes' => 1, 'resolution_minutes' => 2]);

        $service = app(SlaPolicies::class);

        $this->assertSame(['first_response_minutes' => 240, 'resolution_minutes' => 1440], $service->for($this->workspace, TicketPriority::High));
        $this->assertSame(['first_response_minutes' => 1, 'resolution_minutes' => 2], $service->for($other, TicketPriority::High));
    }

    public function test_non_members_get_a_not_found(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/workspaces/acme/sla-policies')->assertNotFound();
    }
}
