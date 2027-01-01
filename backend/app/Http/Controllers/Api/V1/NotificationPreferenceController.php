<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\NotificationPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class NotificationPreferenceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(NotificationPreferences::for($request->user()));
    }

    /**
     * Change the email choice for one or more kinds. Kinds left out keep their current choice.
     */
    public function update(Request $request): JsonResponse
    {
        $kinds = array_keys(NotificationPreferences::KINDS);

        $validated = $request->validate([
            'preferences' => ['required', 'array', 'min:1'],
            'preferences.*' => ['array:email'],
            'preferences.*.email' => ['required', 'boolean'],
        ]);

        $unknown = array_diff(array_keys($validated['preferences']), $kinds);
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'preferences' => 'Unknown notification kind: '.implode(', ', $unknown).'.',
            ]);
        }

        $user = $request->user();
        $stored = $user->notification_preferences ?? [];

        foreach ($validated['preferences'] as $kind => $choice) {
            $stored[$kind] = ['email' => (bool) $choice['email']];
        }

        $user->forceFill(['notification_preferences' => $stored])->save();

        return response()->json(NotificationPreferences::for($user));
    }
}
