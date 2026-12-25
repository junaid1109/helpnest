<?php

namespace App\Http\Requests\Tag;

use App\Models\Tag;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveTagRequest extends FormRequest
{
    public function authorize(): Response
    {
        $tag = $this->route('tag');

        // Returning the policy's response keeps its message, such as who may rename tags.
        return $tag instanceof Tag
            ? Gate::inspect('update', $tag)
            : Gate::inspect('create', [Tag::class, $this->route('workspace')]);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Tag::normalize($this->input('name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tag = $this->route('tag');

        return [
            'name' => [
                $tag ? 'sometimes' : 'required', 'string', 'min:1', 'max:40', 'regex:/^[\p{L}\p{N} _\-]+$/u',
                Rule::unique('tags', 'name')
                    ->where('workspace_id', $this->route('workspace')->id)
                    ->ignore($tag?->id),
            ],
            'color' => ['sometimes', Rule::in(Tag::COLORS)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'This workspace already has a tag with that name.',
            'name.regex' => 'Tags can use letters, numbers, spaces, dashes and underscores.',
        ];
    }
}
