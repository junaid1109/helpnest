<?php

namespace App\Http\Requests\CannedReply;

use App\Models\CannedReply;
use App\Support\CannedReplyRenderer;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveCannedReplyRequest extends FormRequest
{
    public function authorize(): Response
    {
        $reply = $this->route('cannedReply');

        return $reply instanceof CannedReply
            ? Gate::inspect('update', $reply)
            : Gate::inspect('create', [CannedReply::class, $this->route('workspace')]);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('shortcut'))) {
            $shortcut = strtolower(ltrim(trim($this->input('shortcut')), '/'));
            $this->merge(['shortcut' => $shortcut === '' ? null : $shortcut]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $reply = $this->route('cannedReply');
        $required = $reply ? 'sometimes' : 'required';

        return [
            'title' => [$required, 'string', 'max:120'],
            'shortcut' => [
                'sometimes', 'nullable', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/',
                Rule::unique('canned_replies', 'shortcut')
                    ->where('workspace_id', $this->route('workspace')->id)
                    ->ignore($reply?->id),
            ],
            'body' => [$required, 'string', 'max:10000', function (string $attribute, string $value, Closure $fail) {
                $unknown = CannedReplyRenderer::unknownPlaceholders($value);

                if ($unknown !== []) {
                    $fail('Unknown placeholder: '.implode(', ', array_map(fn ($p) => '{{'.$p.'}}', $unknown)).'.');
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'shortcut.unique' => 'Another canned reply already uses this shortcut.',
            'shortcut.regex' => 'Shortcuts can use lowercase letters, numbers, dashes and underscores.',
        ];
    }
}
