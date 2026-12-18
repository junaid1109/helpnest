<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'name' => 'Ayesha',
            'email' => 'ayesha@example.com',
            'password' => 'old-password-123',
        ]);
    }

    public function test_guests_cannot_update_a_profile(): void
    {
        $this->patchJson('/api/v1/profile', ['name' => 'Someone'])->assertUnauthorized();
    }

    public function test_name_can_be_changed_without_a_password(): void
    {
        Sanctum::actingAs($this->user);

        $this->patchJson('/api/v1/profile', ['name' => 'Ayesha Khan'])
            ->assertOk()
            ->assertJsonPath('name', 'Ayesha Khan')
            ->assertJsonPath('email', 'ayesha@example.com');

        $this->assertNotNull($this->user->fresh()->email_verified_at);
    }

    public function test_sending_the_same_email_does_not_need_a_password(): void
    {
        Sanctum::actingAs($this->user);

        $this->patchJson('/api/v1/profile', ['name' => 'Ayesha', 'email' => 'Ayesha@Example.com'])
            ->assertOk();
    }

    public function test_changing_email_needs_the_current_password(): void
    {
        Sanctum::actingAs($this->user);

        $this->patchJson('/api/v1/profile', ['email' => 'new@example.com'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.current_password.0', 'Enter your current password to change your email address.');

        $this->patchJson('/api/v1/profile', ['email' => 'new@example.com', 'current_password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.current_password.0', 'The password is incorrect.');

        $this->assertSame('ayesha@example.com', $this->user->fresh()->email);
    }

    public function test_a_new_email_is_saved_lowercase_and_needs_verifying_again(): void
    {
        Sanctum::actingAs($this->user);

        $this->patchJson('/api/v1/profile', ['email' => ' New@Example.com ', 'current_password' => 'old-password-123'])
            ->assertOk()
            ->assertJsonPath('email', 'new@example.com')
            ->assertJsonPath('email_verified_at', null);
    }

    public function test_email_must_be_unique(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        Sanctum::actingAs($this->user);

        $this->patchJson('/api/v1/profile', ['email' => 'taken@example.com', 'current_password' => 'old-password-123'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_password_change_signs_out_other_devices_only(): void
    {
        $current = $this->user->createToken('laptop')->plainTextToken;
        $this->user->createToken('phone');
        $this->user->createToken('tablet');

        $this->withToken($current)
            ->putJson('/api/v1/profile/password', [
                'current_password' => 'old-password-123',
                'password' => 'brand-new-password-456',
                'password_confirmation' => 'brand-new-password-456',
            ])
            ->assertOk()
            ->assertJsonPath('other_sessions_revoked', 2);

        $this->assertTrue(Hash::check('brand-new-password-456', $this->user->fresh()->password));
        $this->assertSame(['laptop'], $this->user->tokens()->pluck('name')->all());
    }

    public function test_password_change_validates_input(): void
    {
        Sanctum::actingAs($this->user);

        $this->putJson('/api/v1/profile/password', [
            'current_password' => 'wrong',
            'password' => 'old-password-123',
            'password_confirmation' => 'something-else',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password', 'password']);

        $this->assertTrue(Hash::check('old-password-123', $this->user->fresh()->password));
    }

    public function test_new_password_must_differ_from_the_current_one(): void
    {
        Sanctum::actingAs($this->user);

        $this->putJson('/api/v1/profile/password', [
            'current_password' => 'old-password-123',
            'password' => 'old-password-123',
            'password_confirmation' => 'old-password-123',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'Choose a password you are not using now.');
    }
}
