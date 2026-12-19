<?php

namespace Database\Factories;

use App\Enums\TicketChannel;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'subject' => rtrim(fake()->sentence(fake()->numberBetween(4, 9)), '.'),
            'status' => TicketStatus::Open,
            'priority' => fake()->randomElement(TicketPriority::cases()),
            'channel' => fake()->randomElement(TicketChannel::cases()),
        ];
    }

    public function status(TicketStatus $status): static
    {
        return $this->state(fn () => array_filter([
            'status' => $status,
            'solved_at' => in_array($status, [TicketStatus::Solved, TicketStatus::Closed], true) ? now() : null,
            'closed_at' => $status === TicketStatus::Closed ? now() : null,
        ]));
    }

    public function priority(TicketPriority $priority): static
    {
        return $this->state(['priority' => $priority]);
    }

    public function assignedTo(User $user): static
    {
        return $this->state(['assignee_id' => $user->getKey()]);
    }

    /**
     * Raise the ticket for a customer of the same workspace.
     */
    public function forCustomer(Customer $customer): static
    {
        return $this->state([
            'workspace_id' => $customer->workspace_id,
            'customer_id' => $customer->getKey(),
        ]);
    }

    public function unassigned(): static
    {
        return $this->state(['assignee_id' => null]);
    }
}
