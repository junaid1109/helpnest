<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use App\Support\BusinessHours;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BusinessHoursApiTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create(['slug' => 'acme', 'timezone' => 'Asia/Karachi']);
        $this->agent = User::factory()->create();
        $this->workspace->members()->attach($this->agent->id, ['role' => 'agent']);
    }

    private function save(array $payload)
    {
        return $this->putJson('/api/v1/workspaces/acme/business-hours', $payload);
    }

    public function test_a_workspace_works_around_the_clock_until_hours_are_set(): void
    {
        Sanctum::actingAs($this->agent);

        $this->getJson('/api/v1/workspaces/acme/business-hours')
            ->assertOk()
            ->assertJsonPath('always_open', true)
            ->assertJsonPath('days', null)
            ->assertJsonPath('timezone', 'Asia/Karachi')
            ->assertJsonPath('suggested.mon', ['start' => '09:00', 'end' => '17:00']);
    }

    public function test_an_admin_can_set_hours_and_the_time_zone(): void
    {
        Sanctum::actingAs($this->workspace->owner);
        $days = BusinessHours::WEEKDAYS_NINE_TO_FIVE;
        $days['sat'] = ['start' => '10:00', 'end' => '14:00'];

        $this->save(['timezone' => 'Asia/Dubai', 'days' => $days])
            ->assertOk()
            ->assertJsonPath('always_open', false)
            ->assertJsonPath('timezone', 'Asia/Dubai')
            ->assertJsonPath('days.sat', ['start' => '10:00', 'end' => '14:00'])
            ->assertJsonPath('days.sun', null);

        $this->deleteJson('/api/v1/workspaces/acme/business-hours')
            ->assertOk()
            ->assertJsonPath('always_open', true)
            ->assertJsonPath('timezone', 'Asia/Dubai');
    }

    public function test_hours_are_validated(): void
    {
        Sanctum::actingAs($this->workspace->owner);
        $days = BusinessHours::WEEKDAYS_NINE_TO_FIVE;
        $days['mon'] = ['start' => '17:00', 'end' => '09:00'];
        $days['tue'] = ['start' => '9am', 'end' => '17:00'];

        $this->save(['days' => $days])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['days.tue.start' => 'Use a 24-hour time such as 09:00.']);

        $days['tue'] = ['start' => '09:00', 'end' => '17:00'];
        $this->save(['days' => $days])
            ->assertJsonValidationErrors(['days.mon.end' => 'The day has to end after it starts.']);

        $closed = array_fill_keys(BusinessHours::DAYS, null);
        $this->save(['days' => $closed])
            ->assertJsonValidationErrors(['days' => 'Pick at least one working day, or remove business hours to work around the clock.']);

        $this->save(['days' => ['mon' => $days['mon']]])->assertJsonValidationErrors(['days.tue']);
        $this->save(['days' => $closed + ['someday' => null]])->assertJsonValidationErrors(['days' => 'Days must be mon to sun.']);
        $this->save(['timezone' => 'Mars/Base', 'days' => BusinessHours::WEEKDAYS_NINE_TO_FIVE])->assertJsonValidationErrors(['timezone']);

        $this->assertNull($this->workspace->fresh()->business_hours);
    }

    public function test_agents_cannot_change_hours(): void
    {
        Sanctum::actingAs($this->agent);

        $this->save(['days' => BusinessHours::WEEKDAYS_NINE_TO_FIVE])->assertForbidden();
        $this->deleteJson('/api/v1/workspaces/acme/business-hours')->assertForbidden();
    }

    public function test_sla_due_dates_only_count_working_hours(): void
    {
        $this->workspace->update(['business_hours' => BusinessHours::WEEKDAYS_NINE_TO_FIVE]);
        Sanctum::actingAs($this->agent);

        // Friday 16:00 in Karachi. Urgent: 1 hour to reply, 4 hours to solve.
        Carbon::setTestNow('2027-01-01 11:00:00');
        $number = $this->postJson('/api/v1/workspaces/acme/tickets', [
            'subject' => 'Checkout page is blank',
            'priority' => 'urgent',
            'customer' => ['email' => 'usman@northwind.test'],
        ])->assertCreated()->json('number');

        $this->getJson("/api/v1/workspaces/acme/tickets/{$number}")
            ->assertJsonPath('sla.first_response_due_at', '2027-01-01T12:00:00.000000Z')
            ->assertJsonPath('sla.resolution_due_at', '2027-01-04T07:00:00.000000Z');
    }

    public function test_a_pause_over_the_weekend_only_adds_the_working_hours_it_covered(): void
    {
        $this->workspace->update(['business_hours' => BusinessHours::WEEKDAYS_NINE_TO_FIVE]);
        Sanctum::actingAs($this->agent);

        // Opened Friday 10:00 Karachi, high priority: resolution due after 24 working hours.
        Carbon::setTestNow('2027-01-01 05:00:00');
        $number = $this->postJson('/api/v1/workspaces/acme/tickets', [
            'subject' => 'Refund please',
            'priority' => 'high',
            'customer' => ['email' => 'usman@northwind.test'],
        ])->json('number');
        $url = "/api/v1/workspaces/acme/tickets/{$number}/status";

        // Waiting on the customer from Friday 16:00 to Monday 10:00: 2 working hours.
        Carbon::setTestNow('2027-01-01 11:00:00');
        $this->putJson($url, ['status' => 'pending'])->assertOk();
        Carbon::setTestNow('2027-01-04 05:00:00');
        $this->putJson($url, ['status' => 'open'])->assertOk();

        $ticket = Ticket::where('number', $number)->first();
        $this->assertSame(2 * 3600, $ticket->sla_paused_seconds);
        // 26 working hours from Friday 10:00: 7 on Friday, 8 each on Monday and Tuesday, 3 on Wednesday.
        $this->assertSame('Wednesday 12:00', $ticket->resolution_due_at->setTimezone('Asia/Karachi')->format('l H:i'));
    }
}
