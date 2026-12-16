<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class ApiErrorFormatTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_routes_return_not_found_json(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.', 'code' => 'not_found']);
    }

    public function test_missing_models_do_not_leak_class_names(): void
    {
        $workspace = Workspace::factory()->create();
        Sanctum::actingAs($workspace->owner);

        $response = $this->patchJson("/api/v1/workspaces/{$workspace->slug}/members/9999", ['role' => 'agent']);

        $response->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->assertStringNotContainsString('App\\Models', $response->getContent());
    }

    public function test_unauthenticated_requests_return_a_401_code(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.', 'code' => 'unauthenticated']);
    }

    public function test_forbidden_actions_keep_the_policy_message(): void
    {
        $workspace = Workspace::factory()->create();
        $agent = User::factory()->create();
        $workspace->members()->attach($agent->id, ['role' => 'agent']);
        Sanctum::actingAs($agent);

        $this->deleteJson("/api/v1/workspaces/{$workspace->slug}")
            ->assertForbidden()
            ->assertExactJson([
                'message' => 'Only the owner can delete this workspace.',
                'code' => 'forbidden',
            ]);
    }

    public function test_validation_errors_include_field_messages(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['message', 'code', 'errors' => ['email', 'password']]);
    }

    public function test_rate_limited_requests_report_when_to_retry(): void
    {
        foreach (range(1, 10) as $attempt) {
            $this->postJson('/api/v1/auth/login', ['email' => 'x@example.com', 'password' => 'nope']);
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'x@example.com', 'password' => 'nope'])
            ->assertTooManyRequests()
            ->assertJsonPath('code', 'too_many_requests')
            ->assertJsonStructure(['message', 'code', 'retry_after'])
            ->assertHeader('Retry-After');
    }

    public function test_unexpected_errors_hide_details_when_debug_is_off(): void
    {
        config(['app.debug' => false]);
        Route::get('/api/v1/__boom', fn () => throw new RuntimeException('secret internals'));

        $response = $this->getJson('/api/v1/__boom');

        $response->assertServerError()
            ->assertExactJson([
                'message' => 'Something went wrong on our side. Please try again.',
                'code' => 'server_error',
            ]);
    }
}
