<?php

namespace Database\Seeders;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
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
        }

        $this->command?->info('Demo ready. Sign in as '.self::OWNER_EMAIL.' / '.self::PASSWORD);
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
