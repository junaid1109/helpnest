<?php

namespace App\Http\Requests\Ticket;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('ticket'));
    }

    /**
     * "me" is a shortcut for taking the ticket yourself.
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('assignee_id') === 'me') {
            $this->merge(['assignee_id' => $this->user()->id]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // null unassigns the ticket.
            'assignee_id' => [
                'present', 'nullable', 'integer',
                Rule::exists('workspace_user', 'user_id')->where('workspace_id', $this->route('workspace')->id),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assignee_id.present' => 'Give the member to assign, or null to unassign.',
            'assignee_id.exists' => 'The assignee must be a member of this workspace.',
        ];
    }
}
