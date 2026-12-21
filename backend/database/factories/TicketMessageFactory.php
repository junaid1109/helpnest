<?php

namespace Database\Factories;

use App\Enums\MessageType;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TicketMessage>
 */
class TicketMessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ticket_id' => Ticket::factory(),
            'type' => MessageType::Reply,
            'user_id' => User::factory(),
            'body' => fake()->paragraphs(2, true),
        ];
    }

    public function note(): static
    {
        return $this->state(['type' => MessageType::Note]);
    }

    public function fromCustomer(): static
    {
        return $this
            ->state(['type' => MessageType::Reply, 'user_id' => null])
            ->afterMaking(function (TicketMessage $message) {
                $message->customer_id ??= Ticket::whereKey($message->ticket_id)->value('customer_id');
            });
    }
}
