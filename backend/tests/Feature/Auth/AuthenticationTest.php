<?php

namespace Tests\Feature\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    public function test_user_can_login_and_receives_permissions(): void
    {
        $user = $this->userWithRole('department_staff', ['email' => 'staff@test.uz']);

        $response = $this->postJson('/api/v1/auth/login', ['email' => 'STAFF@test.uz', 'password' => 'Secret123']);

        $response->assertOk()
            ->assertJsonPath('data.email', 'staff@test.uz')
            ->assertJsonPath('data.roles.0.name', 'department_staff');
        $this->assertContains('purchase_requests.create', $response->json('data.permissions'));
        $this->assertNotContains('users.manage', $response->json('data.permissions'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.login', 'causer_id' => $user->id]);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_wrong_password_is_rejected_and_logged(): void
    {
        $this->userWithRole('department_staff', ['email' => 'staff@test.uz']);

        $this->postJson('/api/v1/auth/login', ['email' => 'staff@test.uz', 'password' => 'wrong-pass'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation_error')
            ->assertJsonValidationErrors('email');

        $this->assertGuest();
        $this->assertSame(1, ActivityLog::where('action', 'auth.login_failed')->count());
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->inactive()->create(['email' => 'blocked@test.uz']);

        $this->postJson('/api/v1/auth/login', ['email' => 'blocked@test.uz', 'password' => 'Secret123'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
        $this->assertGuest();
    }

    public function test_deactivated_user_session_is_rejected(): void
    {
        $user = $this->userWithRole('department_staff');
        $user->update(['is_active' => false]);

        $this->actingAs($user)->getJson('/api/v1/auth/me')->assertStatus(403)->assertJsonPath('code', 'account_disabled');
    }

    public function test_login_is_rate_limited(): void
    {
        $this->userWithRole('department_staff', ['email' => 'staff@test.uz']);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'staff@test.uz', 'password' => 'bad'])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'staff@test.uz', 'password' => 'Secret123'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'too_many_requests');
    }

    public function test_guest_cannot_access_api(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
        $this->getJson('/api/v1/organizations')->assertStatus(401);
    }

    public function test_guest_without_json_accept_header_gets_json_401_not_redirect(): void
    {
        $this->withHeader('Accept', 'text/html')->get('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_forwarded_for_is_trusted_only_from_internal_proxy(): void
    {
        $this->userWithRole('department_staff', ['email' => 'staff@test.uz']);
        $attempt = fn (string $remote) => $this->withServerVariables(['REMOTE_ADDR' => $remote])
            ->withHeader('X-Forwarded-For', '198.51.100.7')
            ->postJson('/api/v1/auth/login', ['email' => 'staff@test.uz', 'password' => 'wrong-pass'])
            ->assertStatus(422);

        // Tashqi manzil soxta header bilan IP’ni almashtira olmaydi
        $attempt('203.0.113.5');
        $this->assertSame('203.0.113.5', ActivityLog::query()->where('action', 'auth.login_failed')->latest('id')->value('ip_address'));

        // Ichki nginx (Docker tarmog‘i) uzatgan haqiqiy mijoz IP’si qabul qilinadi
        $attempt('172.20.0.5');
        $this->assertSame('198.51.100.7', ActivityLog::query()->where('action', 'auth.login_failed')->latest('id')->value('ip_address'));
    }

    public function test_login_is_limited_per_email_even_from_rotating_addresses(): void
    {
        $this->userWithRole('department_staff', ['email' => 'staff@test.uz']);

        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.$i"])
                ->postJson('/api/v1/auth/login', ['email' => 'staff@test.uz', 'password' => 'wrong-pass'])
                ->assertStatus(422);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->postJson('/api/v1/auth/login', ['email' => 'staff@test.uz', 'password' => 'Secret123'])
            ->assertStatus(429);
    }

    public function test_logout(): void
    {
        $user = $this->userWithRole('department_staff');
        $this->actingAs($user)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.logout', 'causer_id' => $user->id]);
    }

    public function test_password_change_requires_current_password(): void
    {
        $user = $this->userWithRole('department_staff');

        $this->actingAs($user)->putJson('/api/v1/profile/password', [
            'current_password' => 'wrong', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123',
        ])->assertStatus(422)->assertJsonValidationErrors('current_password');

        $this->actingAs($user)->putJson('/api/v1/profile/password', [
            'current_password' => 'Secret123', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123',
        ])->assertOk();
    }
}
