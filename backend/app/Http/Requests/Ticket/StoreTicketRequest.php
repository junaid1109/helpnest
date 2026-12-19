<?php

namespace App\Http\Requests\Ticket;

use App\Enums\TicketChannel;
use App\Enums\TicketPriority;
use App\Models\Ticket;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', [Ticket::class, $this->workspace()]);
    }

    public function workspace(): Workspace
    {
        return $this->route('workspace');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $workspaceId = $this->workspace()->id;

        return [
            'subject' => ['required', 'string', 'min:3', 'max:200'],
            'priority' => ['sometimes', Rule::enum(TicketPriority::class)],
            'channel' => ['sometimes', Rule::enum(TicketChannel::class)],
            'assignee_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('workspace_user', 'user_id')->where('workspace_id', $workspaceId),
            ],
            // Either an existing customer of this workspace, or an email to find or create one.
            'customer_id' => [
                'required_without:customer', 'prohibits:customer', 'integer',
                Rule::exists('customers', 'id')->where('workspace_id', $workspaceId),
            ],
            'customer' => ['required_without:customer_id', 'array'],
            'customer.email' => ['required_with:customer', 'string', 'email', 'max:255'],
            'customer.name' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assignee_id.exists' => 'The assignee must be a member of this workspace.',
            'customer_id.exists' => 'That customer does not belong to this workspace.',
            'customer.required_without' => 'Give a customer_id or a customer email.',
        ];
    }
}
