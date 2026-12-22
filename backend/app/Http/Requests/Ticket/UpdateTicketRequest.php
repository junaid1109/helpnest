<?php

namespace App\Http\Requests\Ticket;

use App\Enums\TicketChannel;
use App\Enums\TicketPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('ticket'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $workspaceId = $this->route('workspace')->id;

        return [
            'subject' => ['sometimes', 'required', 'string', 'min:3', 'max:200'],
            'priority' => ['sometimes', Rule::enum(TicketPriority::class)],
            'channel' => ['sometimes', Rule::enum(TicketChannel::class)],
            'customer_id' => [
                'sometimes', 'integer',
                Rule::exists('customers', 'id')->where('workspace_id', $workspaceId),
            ],
            // Changed through their own endpoints so the rules for them live in one place.
            'status' => ['prohibited'],
            'assignee_id' => ['prohibited'],
            'number' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.exists' => 'That customer does not belong to this workspace.',
            'status.prohibited' => 'Use PUT /tickets/{number}/status to change a ticket\'s status.',
            'assignee_id.prohibited' => 'Use PUT /tickets/{number}/assignee to change who works on a ticket.',
            'number.prohibited' => 'Ticket numbers cannot be changed.',
        ];
    }
}
