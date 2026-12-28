<?php

namespace Tests\Feature\Ticket;

use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use App\Services\TicketPresence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketPresenceTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $hina;

    private User $bilal;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $this->hina = User::factory()->create(['name' => 'Hina']);
        $this->bilal = User::factory()->create(['name' => 'Bilal']);
        $this->workspace->members()->attach([
            $this->hina->id => ['role' => 'agent'],
            $this->bilal->id => ['role' => 'agent'],
        ]);
        $this->ticket = Ticket::factory()->for($this->workspace)->create();
    }

    private function beat(User $user, bool $composing = false)
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/v1/workspaces/acme/tickets/{$this->ticket->number}/presence", ['composing' => $composing]);
    }

    public function test_you_see_the_others_on_the_ticket_but_not_yourself(): void
    {
        $this->beat($this->hina)->assertOk()->assertJsonPath('viewers', []);

        $this->beat($this->bilal)
            ->assertOk()
            ->assertJsonCount(1, 'viewers')
            ->assertJsonPath('viewers.0.name', 'Hina')
            ->assertJsonPath('viewers.0.composing', false);

        $this->beat($this->hina)->assertJsonPath('viewers.0.name', 'Bilal');
    }

    public function test_it_shows_when_someone_is_typing_a_reply(): void
    {
        $this->beat($this->bilal, composing: true);

        $this->beat($this->hina)->assertJsonPath('viewers.0.composing', true);

        $this->beat($this->bilal, composing: false);
        $this->beat($this->hina)->assertJsonPath('viewers.0.composing', false);
    }

    public function test_people_who_stop_sending_heartbeats_drop_off(): void
    {
        $this->beat($this->bilal);

        $this->travel(TicketPresence::TIMEOUT_SECONDS + 1)->seconds();

        $this->beat($this->hina)->assertJsonPath('viewers', []);
    }

    public function test_leaving_removes_you_at_once(): void
    {
        $this->beat($this->bilal);
        $this->deleteJson("/api/v1/workspaces/acme/tickets/{$this->ticket->number}/presence")->assertNoContent();

        $this->beat($this->hina)->assertJsonPath('viewers', []);
    }

    public function test_viewers_are_kept_apart_per_ticket(): void
    {
        $other = Ticket::factory()->for($this->workspace)->create();
        Sanctum::actingAs($this->bilal);
        $this->postJson("/api/v1/workspaces/acme/tickets/{$other->number}/presence")->assertOk();

        $this->beat($this->hina)->assertJsonPath('viewers', []);
    }

    public function test_the_time_someone_arrived_is_kept_between_heartbeats(): void
    {
        $this->beat($this->bilal);
        $since = $this->beat($this->hina)->json('viewers.0.since');

        $this->travel(10)->seconds();
        $this->beat($this->bilal);

        $this->assertSame($since, $this->beat($this->hina)->json('viewers.0.since'));
    }

    public function test_non_members_cannot_join_or_see_the_ticket(): void
    {
        $this->beat(User::factory()->create())->assertNotFound();
    }

    public function test_composing_must_be_true_or_false(): void
    {
        Sanctum::actingAs($this->hina);

        $this->postJson("/api/v1/workspaces/acme/tickets/{$this->ticket->number}/presence", ['composing' => 'maybe'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('composing');
    }
}
