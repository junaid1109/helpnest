<?php

namespace Tests\Feature\Database;

use App\Enums\WorkspaceRole;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_demo_workspaces_and_team(): void
    {
        $this->seed(DemoSeeder::class);

        $owner = User::firstWhere('email', DemoSeeder::OWNER_EMAIL);
        $acme = Workspace::firstWhere('slug', 'acme-support');

        $this->assertNotNull($owner);
        $this->assertSame($owner->id, $acme->owner_id);
        $this->assertSame(WorkspaceRole::Owner, $acme->roleOf($owner));
        $this->assertCount(4, $acme->members);
        $this->assertSame(2, $owner->workspaces()->count());

        $bilal = User::firstWhere('email', 'bilal@helpnest.test');
        $this->assertSame(WorkspaceRole::Agent, $acme->roleOf($bilal));
        $this->assertSame(WorkspaceRole::Admin, Workspace::firstWhere('slug', 'globex-help')->roleOf($bilal));
    }

    public function test_demo_owner_can_sign_in_with_the_documented_password(): void
    {
        $this->seed(DemoSeeder::class);

        $this->postJson('/api/v1/auth/login', [
            'email' => DemoSeeder::OWNER_EMAIL,
            'password' => DemoSeeder::PASSWORD,
        ])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_it_can_run_more_than_once(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame(2, Workspace::count());
        $this->assertSame(4, User::count());
        $this->assertSame(8, Ticket::count());
    }

    public function test_it_adds_sample_tickets_to_the_first_workspace(): void
    {
        $this->seed(DemoSeeder::class);

        $acme = Workspace::where('slug', 'acme-support')->firstOrFail();

        $this->assertSame(range(1, 8), $acme->tickets()->orderBy('number')->pluck('number')->all());
        $this->assertSame(6, $acme->tickets()->active()->count());
        $this->assertSame(2, $acme->tickets()->active()->unassigned()->count());
        $this->assertSame(0, Workspace::where('slug', 'globex-help')->firstOrFail()->tickets()->count());
        $this->assertSame(4, $acme->customers()->count());
        $this->assertSame(0, $acme->tickets()->whereNull('customer_id')->count());
        $this->assertSame(8, TicketMessage::whereNotNull('customer_id')->count());
        $this->assertSame(3, TicketMessage::where('type', 'note')->count());
    }

    public function test_it_does_nothing_in_production(): void
    {
        App::detectEnvironment(fn () => 'production');

        $this->seed(DemoSeeder::class);

        $this->assertSame(0, User::count());
    }
}
