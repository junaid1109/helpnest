<?php

namespace App\Http\Requests\Ticket;

use App\Models\Tag;
use Illuminate\Foundation\Http\FormRequest;

class SyncTicketTagsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('ticket'));
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('tags'))) {
            $this->merge([
                'tags' => array_values(array_unique(array_map(
                    fn ($name) => is_string($name) ? Tag::normalize($name) : $name,
                    $this->input('tags'),
                ))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // The full list of tags the ticket should have; an empty list removes them all.
            'tags' => ['present', 'array', 'max:'.Tag::MAX_PER_TICKET],
            'tags.*' => ['string', 'min:1', 'max:40', 'regex:/^[\p{L}\p{N} _\-]+$/u'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tags.max' => 'A ticket can have at most :max tags.',
            'tags.*.regex' => 'Tags can use letters, numbers, spaces, dashes and underscores.',
        ];
    }
}
