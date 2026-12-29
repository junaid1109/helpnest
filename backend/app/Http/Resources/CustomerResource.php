<?php

namespace App\Http\Resources;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'company' => $this->company,
            'phone' => $this->whenHas('phone'),
            'timezone' => $this->whenHas('timezone'),
            'last_contacted_at' => $this->whenHas('last_contacted_at'),
            'created_at' => $this->whenHas('created_at'),
            'tickets_count' => $this->whenCounted('tickets'),
            'open_tickets_count' => $this->whenCounted('openTickets'),
        ];
    }
}
