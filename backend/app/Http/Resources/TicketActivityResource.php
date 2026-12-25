<?php

namespace App\Http\Resources;

use App\Enums\TicketEvent;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\TicketActivity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TicketActivity
 */
class TicketActivityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event->value,
            'actor' => $this->user_id === null ? null : [
                'id' => $this->user_id,
                'name' => $this->user?->name ?? 'Former team member',
            ],
            'changes' => $this->changes ?? (object) [],
            'summary' => $this->summary(),
            'created_at' => $this->created_at,
        ];
    }

    /**
     * A sentence for the timeline, such as "Hina changed the status from Open to Solved".
     */
    private function summary(): string
    {
        $who = $this->user_id === null ? 'The customer' : ($this->user?->name ?? 'A former team member');
        $changes = $this->changes ?? [];

        return match ($this->event) {
            TicketEvent::Created => "{$who} opened the ticket",
            TicketEvent::StatusChanged => sprintf(
                '%s changed the status from %s to %s',
                $this->user_id === null ? 'A customer reply' : $who,
                TicketStatus::from($changes['status']['from'])->label(),
                TicketStatus::from($changes['status']['to'])->label(),
            ),
            TicketEvent::Assigned => "{$who} assigned the ticket to ".($changes['assignee']['to'] ?? 'someone'),
            TicketEvent::Unassigned => "{$who} unassigned ".($changes['assignee']['from'] ?? 'the ticket'),
            TicketEvent::Updated => "{$who} changed ".$this->describeEdits($changes),
        };
    }

    /**
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     */
    private function describeEdits(array $changes): string
    {
        $parts = collect($changes)->map(fn (array $change, string $field) => match ($field) {
            'priority' => sprintf(
                'the priority from %s to %s',
                TicketPriority::from($change['from'])->label(),
                TicketPriority::from($change['to'])->label(),
            ),
            'subject' => 'the subject',
            'customer' => 'the customer to '.($change['to'] ?? 'nobody'),
            'tags' => $change['to'] === [] ? 'the tags to none' : 'the tags to '.implode(', ', $change['to']),
            default => "the {$field}",
        })->values();

        return $parts->count() > 1
            ? $parts->slice(0, -1)->implode(', ').' and '.$parts->last()
            : (string) $parts->first();
    }
}
