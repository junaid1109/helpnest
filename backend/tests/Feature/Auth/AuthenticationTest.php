<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_register_with_a_first_workspace(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ayesha Khan',
            'email' => 'ayesha@example.com',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
            'workspace_name' => 'Acme Support',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.email', 'ayesha@example.com')
            ->assertJsonPath('workspace.slug', 'acme-support')
            ->assertJsonStructure(['token']);

        $user = User::firstWhere('email', 'ayesha@example.com');
        $this->assertSame('owner', $user->workspaces()->first()->pivot->role);
    }

    public function test_registration_validates_input(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/v1/auth/register', [
            'email' => 'taken@example.com',
            'password' => 'short',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'workspace_name']);
    }

    public function test_a_user_can_log_in_and_fetch_their_profile(): void
    {
        $user = User::factory()->create(['email' => 'agent@example.com']);

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'agent@example.com',
            'password' => 'password',
        ])->assertOk()->json('token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('workspaces', []);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create(['email' => 'agent@example.com']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'agent@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('web')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertCount(0, $user->tokens()->get());
    }

    public function test_guests_cannot_access_protected_routes(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->getJson('/api/v1/workspaces')->assertUnauthorized();
    }
}
