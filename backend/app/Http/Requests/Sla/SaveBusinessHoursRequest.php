<?php

namespace App\Http\Requests\Sla;

use App\Support\BusinessHours;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class SaveBusinessHoursRequest extends FormRequest
{
    private const TIME = '/^([01]\d|2[0-3]):[0-5]\d$|^24:00$/';

    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('workspace'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'timezone' => ['sometimes', 'timezone:all'],
            'days' => ['required', 'array:'.implode(',', BusinessHours::DAYS)],
        ];

        foreach (BusinessHours::DAYS as $day) {
            $rules["days.{$day}"] = ['present', 'nullable', 'array:start,end'];
            $rules["days.{$day}.start"] = ["required_with:days.{$day}", 'string', 'regex:'.self::TIME];
            $rules["days.{$day}.end"] = ["required_with:days.{$day}", 'string', 'regex:'.self::TIME];
        }

        return $rules;
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $days = (array) $this->input('days');

            foreach ($days as $day => $window) {
                if ($window !== null && $window['end'] <= $window['start']) {
                    $validator->errors()->add("days.{$day}.end", 'The day has to end after it starts.');
                }
            }

            if (array_filter($days) === []) {
                $validator->errors()->add('days', 'Pick at least one working day, or remove business hours to work around the clock.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = ['days.array' => 'Days must be mon to sun.'];

        foreach (BusinessHours::DAYS as $day) {
            $messages["days.{$day}.start.regex"] = 'Use a 24-hour time such as 09:00.';
            $messages["days.{$day}.end.regex"] = 'Use a 24-hour time such as 17:30.';
        }

        return $messages;
    }
}
