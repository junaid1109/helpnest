<?php

namespace App\Services;

use App\Enums\TicketEvent;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use BackedEnum;

class TicketActivityLogger
{
    /**
     * Fields whose edits are worth showing in the history.
     */
    private const TRACKED = ['subject', 'priority', 'channel', 'customer'];

    /**
     * @param  array<string, array{from: mixed, to: mixed}>|null  $changes
     */
    public function record(Ticket $ticket, TicketEvent $event, ?User $actor, ?array $changes = null): TicketActivity
    {
        return $ticket->activities()->create([
            'user_id' => $actor?->id,
            'event' => $event,
            'changes' => $changes === [] ? null : $changes,
        ]);
    }

    /**
     * Snapshot the tracked fields before a save, so the differences can be logged after it.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Ticket $ticket): array
    {
        return collect(self::TRACKED)
            ->mapWithKeys(fn (string $field) => [$field => $this->plain(match ($field) {
                // Names are kept rather than ids so the history still reads well after a deletion.
                'customer' => $ticket->customer_id === null ? null : Customer::whereKey($ticket->customer_id)->value('name'),
                default => $ticket->getAttribute($field),
            })])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $before
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public function diff(array $before, Ticket $ticket): array
    {
        $after = $this->snapshot($ticket);

        return collect($before)
            ->filter(fn (mixed $value, string $field) => $after[$field] !== $value)
            ->map(fn (mixed $value, string $field) => ['from' => $value, 'to' => $after[$field]])
            ->all();
    }

    private function plain(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }
}
