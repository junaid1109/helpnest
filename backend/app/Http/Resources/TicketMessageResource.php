<?php

namespace App\Http\Resources;

use App\Models\TicketMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TicketMessage
 */
class TicketMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'body' => $this->body,
            'author' => $this->author(),
            'attachments' => MessageAttachmentResource::collection($this->whenLoaded('attachments', fn () => $this->attachments, [])),
            'created_at' => $this->created_at,
        ];
    }

    /**
     * @return array{type: string, id: int|null, name: string}
     */
    private function author(): array
    {
        if ($this->customer_id !== null) {
            return ['type' => 'customer', 'id' => $this->customer_id, 'name' => $this->customer?->name ?? 'Customer'];
        }

        return ['type' => 'agent', 'id' => $this->user_id, 'name' => $this->user?->name ?? 'Former team member'];
    }
}
