<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class ProfileService
{
    /**
     * Update the user's name and email. A new email address has to be verified again.
     *
     * @param  array{name?: string, email?: string}  $attributes
     */
    public function update(User $user, array $attributes): User
    {
        $user->fill(collect($attributes)->only(['name', 'email'])->all());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return $user;
    }

    /**
     * Change the password and sign out every other device.
     *
     * @return int The number of other sessions that were signed out.
     */
    public function changePassword(User $user, string $password): int
    {
        return DB::transaction(function () use ($user, $password) {
            $user->forceFill(['password' => $password])->save();

            $current = $user->currentAccessToken();

            return $user->tokens()
                ->when($current instanceof PersonalAccessToken, fn ($query) => $query->whereKeyNot($current->getKey()))
                ->delete();
        });
    }
}
