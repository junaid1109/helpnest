<?php

namespace App\Http\Requests\Ticket;

use App\Enums\MessageType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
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
            'body' => ['required_without:attachments', 'nullable', 'string', 'max:20000'],
            'attachments' => ['sometimes', 'array', 'max:'.config('helpnest.attachments.max_files')],
            'attachments.*' => [
                'file',
                'max:'.config('helpnest.attachments.max_size_kb'),
                'mimes:'.implode(',', config('helpnest.attachments.allowed')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxMb = round(config('helpnest.attachments.max_size_kb') / 1024, 1);

        return [
            'body.required_without' => 'Write a message or attach a file.',
            'attachments.max' => 'Attach at most :max files to one message.',
            'attachments.*.max' => "Each file can be at most {$maxMb} MB.",
            'attachments.*.mimes' => 'This type of file cannot be attached.',
        ];
    }

    /**
     * @return list<UploadedFile>
     */
    public function uploadedFiles(): array
    {
        return array_values($this->file('attachments', []));
    }

    public function messageType(): MessageType
    {
        return MessageType::from($this->validated('type', MessageType::Reply->value));
    }
}
