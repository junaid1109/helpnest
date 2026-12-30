<?php

namespace App\Http\Resources;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ticket
 */
class TicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'reference' => $this->reference,
            'subject' => $this->subject,
            'status' => $this->status->value,
            'next_statuses' => array_map(fn ($status) => $status->value, $this->status->transitions()),
            'priority' => $this->priority->value,
            'channel' => $this->channel->value,
            'customer' => CustomerResource::make($this->whenLoaded('customer')),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? [
                'id' => $this->assignee->id,
                'name' => $this->assignee->name,
            ] : null),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'first_responded_at' => $this->first_responded_at,
            'sla' => [
                'first_response_due_at' => $this->first_response_due_at,
                'resolution_due_at' => $this->resolution_due_at,
                'paused' => $this->sla_paused_at !== null,
                'first_response_breached' => $this->first_response_breached_at !== null,
                'resolution_breached' => $this->resolution_breached_at !== null,
            ],
            'solved_at' => $this->solved_at,
            'closed_at' => $this->closed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
