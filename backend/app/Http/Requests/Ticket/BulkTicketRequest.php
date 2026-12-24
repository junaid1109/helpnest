<?php

namespace App\Http\Requests\Ticket;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkTicketRequest extends FormRequest
{
    public const MAX_TICKETS = 100;

    public const ACTIONS = ['assign', 'status', 'close'];

    public function authorize(): bool
    {
        return $this->user()->can('viewAny', [Ticket::class, $this->route('workspace')]);
    }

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
            'numbers' => ['required', 'array', 'min:1', 'max:'.self::MAX_TICKETS],
            'numbers.*' => ['integer', 'min:1', 'distinct'],
            'action' => ['required', Rule::in(self::ACTIONS)],
            'assignee_id' => [
                'exclude_unless:action,assign', 'present', 'nullable', 'integer',
                Rule::exists('workspace_user', 'user_id')->where('workspace_id', $this->route('workspace')->id),
            ],
            'status' => ['exclude_unless:action,status', 'required', Rule::enum(TicketStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'numbers.max' => 'Pick at most '.self::MAX_TICKETS.' tickets at a time.',
            'assignee_id.present' => 'Give the member to assign, or null to unassign.',
            'assignee_id.exists' => 'The assignee must be a member of this workspace.',
        ];
    }
}
