<?php

namespace App\Http\Requests\Customer;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('customer'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Customer::normalizeEmail($this->input('email'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $customer = $this->route('customer');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => [
                'sometimes', 'required', 'email', 'max:255',
                Rule::unique('customers', 'email')->where('workspace_id', $customer->workspace_id)->ignore($customer->id),
            ],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[0-9 +().\-]+$/'],
            'company' => ['sometimes', 'nullable', 'string', 'max:120'],
            'timezone' => ['sometimes', 'nullable', 'timezone:all'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'Another customer in this workspace already uses this email.',
            'phone.regex' => 'Use digits, spaces and + ( ) - . only.',
        ];
    }
}
