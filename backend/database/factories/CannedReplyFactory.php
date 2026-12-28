<?php

namespace Database\Factories;

use App\Models\CannedReply;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CannedReply>
 */
class CannedReplyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'title' => rtrim(fake()->sentence(3), '.'),
            'shortcut' => null,
            'body' => "Hi {{customer.first_name}},\n\n".fake()->paragraph()."\n\n{{agent.first_name}}",
        ];
    }
}
