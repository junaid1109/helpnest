<?php

namespace App\Http\Requests\Ticket;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListTicketsRequest extends FormRequest
{
    public const SORTS = ['urgency', 'newest', 'oldest', 'updated'];

    public function authorize(): bool
    {
        return $this->user()->can('viewAny', [Ticket::class, $this->route('workspace')]);
    }

    /**
     * Accept "status=open,pending" as well as "status[]=open&status[]=pending".
     */
    protected function prepareForValidation(): void
    {
        foreach (['status', 'priority'] as $key) {
            if (is_string($this->query($key))) {
                $this->merge([$key => array_values(array_filter(explode(',', $this->query($key))))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'array'],
            'status.*' => [Rule::in([...array_column(TicketStatus::cases(), 'value'), 'active'])],
            'priority' => ['sometimes', 'array'],
            'priority.*' => [Rule::enum(TicketPriority::class)],
            // A member id, "me" for your own tickets or "none" for unassigned ones.
            'assignee' => ['sometimes', 'string', 'regex:/^(me|none|\d+)$/'],
            'customer' => ['sometimes', 'integer'],
            'tag' => ['sometimes', 'string', 'max:40'],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'sort' => ['sometimes', Rule::in(self::SORTS)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assignee.regex' => 'Use a member id, "me" or "none".',
        ];
    }
}
