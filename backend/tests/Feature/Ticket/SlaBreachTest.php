<?php

namespace Tests\Feature\Ticket;

use App\Enums\TicketEvent;
use App\Models\TicketActivity;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SlaBreachTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-30 09:00:00');
        $workspace = Workspace::factory()->create(['slug' => 'acme']);
        $agent = User::factory()->create();
        $workspace->members()->attach($agent->id, ['role' => 'agent']);
        Sanctum::actingAs($agent);
    }

    /** Urgent tickets are due a first reply in 1 hour and a solution in 4. */
    private function openUrgent(): int
    {
        return $this->postJson('/api/v1/workspaces/acme/tickets', [
            'subject' => 'Checkout page is blank',
            'priority' => 'urgent',
            'customer' => ['email' => 'usman@northwind.test'],
        ])->assertCreated()->json('number');
    }

    private function sla(int $number): array
    {
        return $this->getJson("/api/v1/workspaces/acme/tickets/{$number}")->assertOk()->json('sla');
    }

    private function check(): void
    {
        $this->artisan('helpnest:flag-sla-breaches')->assertSuccessful();
    }

    public function test_nothing_is_flagged_before_the_due_date(): void
    {
        $number = $this->openUrgent();

        Carbon::setTestNow('2026-12-30 09:59:00');
        $this->artisan('helpnest:flag-sla-breaches')
            ->expectsOutput('Flagged 0 missed first responses and 0 missed resolutions.')
            ->assertSuccessful();

        $this->assertFalse($this->sla($number)['first_response_breached']);
    }

    public function test_a_ticket_with_no_reply_past_its_due_date_is_flagged_once(): void
    {
        $number = $this->openUrgent();

        Carbon::setTestNow('2026-12-30 10:00:00');
        $this->artisan('helpnest:flag-sla-breaches')
            ->expectsOutput('Flagged 1 missed first responses and 0 missed resolutions.')
            ->assertSuccessful();
        $this->check();

        $sla = $this->sla($number);
        $this->assertTrue($sla['first_response_breached']);
        $this->assertFalse($sla['resolution_breached']);

        $logged = TicketActivity::where('event', TicketEvent::SlaBreached)->get();
        $this->assertCount(1, $logged);
        $this->assertSame(['target' => ['from' => null, 'to' => 'first_response']], $logged->first()->changes);
        $this->assertNull($logged->first()->user_id);
    }

    public function test_a_late_reply_still_counts_as_a_miss(): void
    {
        $number = $this->openUrgent();

        Carbon::setTestNow('2026-12-30 10:30:00');
        $this->postJson("/api/v1/workspaces/acme/tickets/{$number}/messages", [
            'type' => 'reply', 'body' => 'Sorry for the wait, looking now.',
        ])->assertCreated();
        $this->check();

        $this->assertTrue($this->sla($number)['first_response_breached']);
    }

    public function test_a_reply_in_time_is_not_flagged(): void
    {
        $number = $this->openUrgent();

        Carbon::setTestNow('2026-12-30 09:30:00');
        $this->postJson("/api/v1/workspaces/acme/tickets/{$number}/messages", [
            'type' => 'reply', 'body' => 'Looking now.',
        ])->assertCreated();
        Carbon::setTestNow('2026-12-30 12:00:00');
        $this->check();

        $this->assertFalse($this->sla($number)['first_response_breached']);
    }

    public function test_an_open_ticket_past_its_resolution_date_is_flagged(): void
    {
        $number = $this->openUrgent();

        Carbon::setTestNow('2026-12-30 13:00:00');
        $this->check();

        $this->assertTrue($this->sla($number)['resolution_breached']);
    }

    public function test_time_spent_waiting_on_the_customer_does_not_count(): void
    {
        $number = $this->openUrgent();
        $url = "/api/v1/workspaces/acme/tickets/{$number}/status";

        Carbon::setTestNow('2026-12-30 10:00:00');
        $this->putJson($url, ['status' => 'pending'])->assertOk();

        // Past the original due date, but the clock has been stopped since 10:00.
        Carbon::setTestNow('2026-12-30 15:00:00');
        $this->check();
        $this->assertFalse($this->sla($number)['resolution_breached']);

        $this->putJson($url, ['status' => 'open'])->assertOk();
        Carbon::setTestNow('2026-12-30 17:59:00');
        $this->check();
        $this->assertFalse($this->sla($number)['resolution_breached']);

        Carbon::setTestNow('2026-12-30 18:00:00');
        $this->check();
        $this->assertTrue($this->sla($number)['resolution_breached']);
    }

    public function test_a_ticket_solved_late_is_flagged(): void
    {
        $number = $this->openUrgent();

        Carbon::setTestNow('2026-12-30 14:00:00');
        $this->putJson("/api/v1/workspaces/acme/tickets/{$number}/status", ['status' => 'solved'])->assertOk();
        $this->check();

        $this->assertTrue($this->sla($number)['resolution_breached']);
    }

    public function test_lowering_the_priority_clears_a_miss_that_is_no_longer_due(): void
    {
        $number = $this->openUrgent();
        Carbon::setTestNow('2026-12-30 10:30:00');
        $this->check();

        $this->patchJson("/api/v1/workspaces/acme/tickets/{$number}", ['priority' => 'normal'])->assertOk();

        $sla = $this->sla($number);
        $this->assertFalse($sla['first_response_breached']);
        $this->assertSame('2026-12-30T17:00:00.000000Z', $sla['first_response_due_at']);
    }

    public function test_the_check_runs_every_minute(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('helpnest:flag-sla-breaches')
            ->assertSuccessful();
    }
}
