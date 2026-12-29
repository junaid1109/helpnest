<?php

namespace App\Http\Requests\Sla;

use App\Enums\TicketPriority;
use App\Models\SlaPolicy;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveSlaPoliciesRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('workspace'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $minutes = ['present', 'nullable', 'integer', 'min:1', 'max:'.SlaPolicy::MAX_MINUTES];

        return [
            'policies' => ['required', 'array', 'min:1', 'max:'.count(TicketPriority::cases())],
            'policies.*.priority' => ['required', 'distinct', Rule::enum(TicketPriority::class)],
            'policies.*.first_response_minutes' => $minutes,
            'policies.*.resolution_minutes' => $minutes,
        ];
    }

    /**
     * A ticket cannot be solved before it has been answered, so resolution can't be the shorter target.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            foreach ((array) $this->input('policies') as $index => $policy) {
                $response = $policy['first_response_minutes'] ?? null;
                $resolution = $policy['resolution_minutes'] ?? null;

                if (is_int($response) && is_int($resolution) && $resolution < $response) {
                    $validator->errors()->add(
                        "policies.{$index}.resolution_minutes",
                        'The resolution target cannot be shorter than the first response target.',
                    );
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $days = SlaPolicy::MAX_MINUTES / 1440;

        return [
            'policies.*.priority.distinct' => 'Each priority can appear only once.',
            'policies.*.first_response_minutes.max' => "Targets can be at most {$days} days.",
            'policies.*.resolution_minutes.max' => "Targets can be at most {$days} days.",
        ];
    }
}
