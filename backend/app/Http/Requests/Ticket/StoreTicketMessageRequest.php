<?php

namespace App\Http\Requests\Ticket;

use App\Enums\MessageType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTicketMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('ticket'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', Rule::enum(MessageType::class)],
            'body' => ['required', 'string', 'max:20000'],
        ];
    }

    public function messageType(): MessageType
    {
        return MessageType::from($this->validated('type', MessageType::Reply->value));
    }
}
