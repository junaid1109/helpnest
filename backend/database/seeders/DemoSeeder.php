<?php

namespace Database\Seeders;

use App\Enums\MessageType;
use App\Enums\TicketChannel;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\WorkspaceRole;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use App\Services\TicketSla;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;

/**
 * Seeds a ready-to-explore demo: two workspaces and a small support team.
 *
 * Safe to run more than once; existing demo records are reused.
 * Every demo account uses the password "password".
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public const OWNER_EMAIL = 'demo@helpnest.test';

    /**
     * @var array<string, array{name: string, timezone: string, plan: string, team: array<string, array{name: string, role: WorkspaceRole}>}>
     */
    private const WORKSPACES = [
        'acme-support' => [
            'name' => 'Acme Support',
            'timezone' => 'Asia/Karachi',
            'plan' => 'pro',
            'team' => [
                'sara@helpnest.test' => ['name' => 'Sara Ahmed', 'role' => WorkspaceRole::Admin],
                'bilal@helpnest.test' => ['name' => 'Bilal Raza', 'role' => WorkspaceRole::Agent],
                'hina@helpnest.test' => ['name' => 'Hina Malik', 'role' => WorkspaceRole::Agent],
            ],
        ],
        'globex-help' => [
            'name' => 'Globex Help Center',
            'timezone' => 'Europe/London',
            'plan' => 'free',
            'team' => [
                'bilal@helpnest.test' => ['name' => 'Bilal Raza', 'role' => WorkspaceRole::Admin],
            ],
        ],
    ];

    /**
     * Sample tickets for the first workspace: subject, status, priority, channel, assignee email.
     *
     * @var list<array{0: string, 1: TicketStatus, 2: TicketPriority, 3: TicketChannel, 4: string|null}>
     */
    private const ACME_TICKETS = [
        ['Checkout page shows a blank screen on Safari', TicketStatus::Open, TicketPriority::Urgent, TicketChannel::Email, 'sara@helpnest.test'],
        ['Invoice for November has the wrong tax rate', TicketStatus::Open, TicketPriority::High, TicketChannel::Email, 'bilal@helpnest.test'],
        ['How do I add a second admin to our account?', TicketStatus::Open, TicketPriority::Normal, TicketChannel::Web, null],
        ['Password reset email never arrives', TicketStatus::Pending, TicketPriority::High, TicketChannel::Chat, 'hina@helpnest.test'],
        ['Feature request: export reports to CSV', TicketStatus::OnHold, TicketPriority::Low, TicketChannel::Web, null],
        ['Mobile app crashes when uploading a photo', TicketStatus::Open, TicketPriority::High, TicketChannel::Api, 'bilal@helpnest.test'],
        ['Can we change the billing date to the 1st?', TicketStatus::Solved, TicketPriority::Normal, TicketChannel::Phone, 'sara@helpnest.test'],
        ['Thanks for the quick fix yesterday', TicketStatus::Closed, TicketPriority::Low, TicketChannel::Email, 'hina@helpnest.test'],
    ];

    /**
     * Customers of the first workspace, matched to the sample tickets in turn.
     *
     * @var array<string, array{name: string, company: string|null}>
     */
    private const ACME_CUSTOMERS = [
        'usman@northwind.test' => ['name' => 'Usman Tariq', 'company' => 'Northwind Traders'],
        'emma@brightlane.test' => ['name' => 'Emma Clarke', 'company' => 'Brightlane'],
        'farah.khan@mail.test' => ['name' => 'Farah Khan', 'company' => null],
        'li.wei@contoso.test' => ['name' => 'Li Wei', 'company' => 'Contoso'],
    ];

    public function run(): void
    {
        if (App::isProduction()) {
            $this->command?->warn('Skipping demo data in production.');

            return;
        }

        $owner = $this->user(self::OWNER_EMAIL, 'Demo Owner');

        foreach (self::WORKSPACES as $slug => $config) {
            $workspace = Workspace::firstOrCreate(['slug' => $slug], [
                'owner_id' => $owner->id,
                'name' => $config['name'],
                'timezone' => $config['timezone'],
                'plan' => $config['plan'],
            ]);

            $members = [$owner->id => ['role' => WorkspaceRole::Owner->value]];

            foreach ($config['team'] as $email => $member) {
                $members[$this->user($email, $member['name'])->id] = ['role' => $member['role']->value];
            }

            $workspace->members()->syncWithoutDetaching($members);

            if ($slug === 'acme-support' && ! $workspace->tickets()->withTrashed()->exists()) {
                $this->seedTickets($workspace);
            }
        }

        $this->command?->info('Demo ready. Sign in as '.self::OWNER_EMAIL.' / '.self::PASSWORD);
    }

    private function seedTickets(Workspace $workspace): void
    {
        $workspaceId = $workspace->id;
        $customers = [];

        foreach (self::ACME_CUSTOMERS as $email => $customer) {
            $customers[] = Customer::findOrCreateForWorkspace($workspaceId, $email, $customer)->id;
        }

        foreach (self::ACME_TICKETS as $index => [$subject, $status, $priority, $channel, $assignee]) {
            $openedAt = now()->subHours((count(self::ACME_TICKETS) - $index) * 5);

            $finished = ! $status->isActive();

            // forceFill rather than the factory: seeders also run where Faker is not installed.
            $ticket = (new Ticket)->forceFill([
                'workspace_id' => $workspaceId,
                'customer_id' => $customers[$index % count($customers)],
                'subject' => $subject,
                'status' => $status,
                'priority' => $priority,
                'channel' => $channel,
                'assignee_id' => $assignee ? User::where('email', $assignee)->value('id') : null,
                'solved_at' => $finished ? $openedAt->copy()->addHours(3) : null,
                'closed_at' => $status === TicketStatus::Closed ? $openedAt->copy()->addHours(4) : null,
                'created_at' => $openedAt,
                'updated_at' => $openedAt,
            ]);
            $ticket->setRelation('workspace', $workspace);
            app(TicketSla::class)->start($ticket)->save();

            $this->seedConversation($ticket, $openedAt);
        }
    }

    /**
     * The customer's opening message, and for tickets someone has picked up, a note and a reply.
     */
    private function seedConversation(Ticket $ticket, CarbonInterface $openedAt): void
    {
        $ticket->messages()->forceCreate([
            'ticket_id' => $ticket->id,
            'type' => MessageType::Reply,
            'customer_id' => $ticket->customer_id,
            'body' => "Hi, {$ticket->subject}. Could you take a look?",
            'created_at' => $openedAt,
            'updated_at' => $openedAt,
        ]);

        if ($ticket->assignee_id === null || $ticket->status === TicketStatus::Open) {
            return;
        }

        $ticket->messages()->forceCreate([
            'ticket_id' => $ticket->id,
            'type' => MessageType::Note,
            'user_id' => $ticket->assignee_id,
            'body' => 'Reproduced this on our side, working on it.',
            'created_at' => $openedAt->copy()->addHour(),
            'updated_at' => $openedAt->copy()->addHour(),
        ]);

        $repliedAt = $openedAt->copy()->addHours(2);
        $ticket->messages()->forceCreate([
            'ticket_id' => $ticket->id,
            'type' => MessageType::Reply,
            'user_id' => $ticket->assignee_id,
            'body' => 'Thanks for your patience. This is sorted now, let us know if anything else comes up.',
            'created_at' => $repliedAt,
            'updated_at' => $repliedAt,
        ]);
        $ticket->forceFill(['first_responded_at' => $repliedAt])->saveQuietly();
    }

    private function user(string $email, string $name): User
    {
        return User::firstOrCreate(['email' => $email], [
            'name' => $name,
            'password' => self::PASSWORD,
            'email_verified_at' => now(),
        ]);
    }
}
