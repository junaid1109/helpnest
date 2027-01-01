<?php

namespace App\Http\Requests\Workspace;

use App\Services\SolvedTicketCloser;
use Illuminate\Foundation\Http\FormRequest;

class UpdateWorkspaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('workspace'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'timezone' => ['sometimes', 'timezone:all'],
            'settings' => ['sometimes', 'array'],
            'portal_enabled' => ['sometimes', 'boolean'],
            'auto_close_after_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.SolvedTicketCloser::MAX_DAYS],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'auto_close_after_days.min' => 'Solved tickets need at least a day before they close.',
            'auto_close_after_days.max' => 'Solved tickets can wait at most '.SolvedTicketCloser::MAX_DAYS.' days before they close.',
        ];
    }
}
