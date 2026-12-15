<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(private readonly WorkspaceService $workspaces) {}

    /**
     * Register a new user together with their first workspace.
     *
     * @param  array{name: string, email: string, password: string, workspace_name: string, device_name?: string|null}  $data
     * @return array{user: User, workspace: Workspace, token: string}
     */
    public function register(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $workspace = $this->workspaces->create($user, ['name' => $data['workspace_name']]);

            return [
                'user' => $user,
                'workspace' => $workspace,
                'token' => $this->issueToken($user, $data['device_name'] ?? null),
            ];
        });
    }

    /**
     * @return array{user: User, token: string}
     *
     * @throws ValidationException
     */
    public function login(string $email, string $password, ?string $deviceName = null): array
    {
        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        return [
            'user' => $user,
            'token' => $this->issueToken($user, $deviceName),
        ];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }

    private function issueToken(User $user, ?string $deviceName): string
    {
        return $user->createToken($deviceName ?: 'web')->plainTextToken;
    }
}
